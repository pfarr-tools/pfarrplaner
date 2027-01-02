<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\CalDAV\Xml;

use App\CalDAV\Data\DavNamespaces;
use App\CalDAV\Data\DavProperty;
use App\CalDAV\Data\DavPropertyName;
use App\CalDAV\Data\DavResponseEntry;
use DOMDocument;
use DOMElement;
use RuntimeException;

/**
 * Erzeugt valide WebDAV-/CalDAV-XML-Antworten über DOMDocument.
 */
class DavXmlResponseBuilder
{
    /**
     * Erstellt eine Multi-Status-Antwort.
     *
     * @param  list<DavResponseEntry>  $entries  Einzelne Resource-Responses.
     */
    public function multistatus(array $entries, ?string $syncToken = null): string
    {
        $document = $this->document();
        $root = $this->root($document, 'multistatus');
        foreach ($entries as $entry) {
            $root->appendChild($this->responseElement($document, $entry));
        }
        if ($syncToken !== null) {
            $token = $document->createElementNS(DavNamespaces::DAV, 'd:sync-token');
            $token->appendChild($document->createTextNode($syncToken));
            $root->appendChild($token);
        }

        return $this->serialize($document);
    }

    /**
     * Erstellt eine DAV-Fehlerantwort.
     */
    public function error(?string $condition): string
    {
        $document = $this->document();
        $root = $this->root($document, 'error');
        if ($condition !== null && $condition !== '') {
            $root->appendChild($this->createElement($document, DavPropertyName::fromKey($condition)));
        }

        return $this->serialize($document);
    }

    /**
     * Erstellt das leere Wurzelelement mit allen benötigten Namespaces.
     */
    private function root(DOMDocument $document, string $localName): DOMElement
    {
        $root = $document->createElementNS(DavNamespaces::DAV, 'd:'.$localName);
        if (! $root instanceof DOMElement) {
            throw new RuntimeException('DAV-XML konnte nicht erzeugt werden.');
        }
        foreach ([
            'd' => DavNamespaces::DAV,
            'c' => DavNamespaces::CALDAV,
            'cs' => DavNamespaces::CALENDARSERVER,
            'ical' => DavNamespaces::ICAL,
        ] as $prefix => $namespace) {
            $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:'.$prefix, $namespace);
        }
        $document->appendChild($root);

        return $root;
    }

    /**
     * Erzeugt ein leeres XML-Dokument mit Version und UTF-8-Kodierung.
     */
    private function document(): DOMDocument
    {
        return new DOMDocument('1.0', 'utf-8');
    }

    /**
     * Serialisiert das Dokument als XML-Text.
     */
    private function serialize(DOMDocument $document): string
    {
        $xml = $document->saveXML();

        return $xml === false ? '' : $xml;
    }

    /**
     * Erzeugt eine einzelne DAV-Response.
     */
    private function responseElement(DOMDocument $document, DavResponseEntry $entry): DOMElement
    {
        $response = $document->createElementNS(DavNamespaces::DAV, 'd:response');
        $href = $document->createElementNS(DavNamespaces::DAV, 'd:href');
        $href->appendChild($document->createTextNode($entry->href));
        $response->appendChild($href);
        if ($entry->status !== null) {
            $response->appendChild($this->statusElement($document, $entry->status));

            return $response;
        }
        $response->appendChild($this->propstatElement($document, $entry->properties, 200));
        if ($entry->notFoundProperties !== []) {
            $response->appendChild($this->propstatElement($document, array_map(
                static fn (DavPropertyName $name): DavProperty => DavProperty::blank($name),
                $entry->notFoundProperties,
            ), 404));
        }

        return $response;
    }

    /**
     * Erzeugt ein `propstat` mit Eigenschaften und Status.
     *
     * @param  list<DavProperty>  $properties  Eigenschaften.
     */
    private function propstatElement(DOMDocument $document, array $properties, int $status): DOMElement
    {
        $propstat = $document->createElementNS(DavNamespaces::DAV, 'd:propstat');
        $prop = $document->createElementNS(DavNamespaces::DAV, 'd:prop');
        foreach ($properties as $property) {
            $prop->appendChild($this->propertyElement($document, $property));
        }
        $propstat->appendChild($prop);
        $propstat->appendChild($this->statusElement($document, $status));

        return $propstat;
    }

    /**
     * Erzeugt ein Status-Element mit HTTP-Statustext.
     */
    private function statusElement(DOMDocument $document, int $status): DOMElement
    {
        $element = $document->createElementNS(DavNamespaces::DAV, 'd:status');
        $element->appendChild($document->createTextNode('HTTP/1.1 '.$status.' '.$this->reasonPhrase($status)));

        return $element;
    }

    /**
     * Erzeugt ein einzelnes Eigenschaftselement.
     */
    private function propertyElement(DOMDocument $document, DavProperty $property): DOMElement
    {
        $element = $this->createElement($document, $property->name);
        switch ($property->kind) {
            case 'text':
                $element->appendChild($document->createTextNode($property->value));
                break;
            case 'href':
                $href = $document->createElementNS(DavNamespaces::DAV, 'd:href');
                $href->appendChild($document->createTextNode($property->value));
                $element->appendChild($href);
                break;
            case 'elements':
                foreach ($property->children as $childKey) {
                    $element->appendChild($this->createElement($document, DavPropertyName::fromKey($childKey)));
                }
                break;
            case 'privileges':
                foreach ($property->children as $privilege) {
                    $container = $document->createElementNS(DavNamespaces::DAV, 'd:privilege');
                    $container->appendChild($this->createElement($document, new DavPropertyName(DavNamespaces::DAV, $privilege)));
                    $element->appendChild($container);
                }
                break;
            case 'reports':
                foreach ($property->children as $reportKey) {
                    $supported = $document->createElementNS(DavNamespaces::DAV, 'd:supported-report');
                    $report = $document->createElementNS(DavNamespaces::DAV, 'd:report');
                    $report->appendChild($this->createElement($document, DavPropertyName::fromKey($reportKey)));
                    $supported->appendChild($report);
                    $element->appendChild($supported);
                }
                break;
            case 'components':
                foreach ($property->children as $component) {
                    $comp = $document->createElementNS(DavNamespaces::CALDAV, 'c:comp');
                    $comp->setAttribute('name', $component);
                    $element->appendChild($comp);
                }
                break;
            case 'blank':
                break;
            default:
                throw new RuntimeException('Unbekannter Eigenschaftstyp: '.$property->kind);
        }

        return $element;
    }

    /**
     * Erzeugt ein namespace-korrektes Element.
     */
    private function createElement(DOMDocument $document, DavPropertyName $name): DOMElement
    {
        $qualified = DavNamespaces::qualifiedName($name->namespace, $name->localName);
        $element = $document->createElementNS($name->namespace, $qualified);
        if (! $element instanceof DOMElement) {
            throw new RuntimeException('XML-Element konnte nicht erzeugt werden.');
        }

        return $element;
    }

    /**
     * Liefert den HTTP-Statustext für bekannte Statuscodes.
     */
    private function reasonPhrase(int $status): string
    {
        return match ($status) {
            200 => 'OK',
            207 => 'Multi-Status',
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            405 => 'Method Not Allowed',
            409 => 'Conflict',
            413 => 'Payload Too Large',
            429 => 'Too Many Requests',
            507 => 'Insufficient Storage',
            default => 'Internal Server Error',
        };
    }
}
