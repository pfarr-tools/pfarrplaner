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

use App\CalDAV\Data\DavCalendarFilter;
use App\CalDAV\Data\DavNamespaces;
use App\CalDAV\Data\DavPropertyName;
use App\CalDAV\Data\PropfindRequest;
use App\CalDAV\Data\ReportRequest;
use App\CalDAV\Enums\DavReportType;
use App\CalDAV\Enums\PropfindMode;
use App\CalDAV\Exceptions\DavException;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;

/**
 * Sicherer, namespace-bewusster Parser für WebDAV-/CalDAV-Anfragen.
 */
class DavXmlRequestParser
{
    /**
     * Parst eine PROPFIND-Anfrage; ein leerer Body bedeutet `allprop`.
     */
    public function parsePropfind(?string $body): PropfindRequest
    {
        if ($body === null || trim($body) === '') {
            return new PropfindRequest(PropfindMode::ALLPROP);
        }
        $root = $this->loadRoot($body);
        if (($root->namespaceURI ?? '') !== DavNamespaces::DAV || $root->localName !== 'propfind') {
            throw new DavException(400, null, 'Ungültige PROPFIND-Anfrage.');
        }

        $mode = PropfindMode::ALLPROP;
        $properties = [];
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI !== DavNamespaces::DAV) {
                continue;
            }
            if ($child->localName === 'prop') {
                $mode = PropfindMode::PROPS;
                $properties = $this->propertyNames($child);
            } elseif ($child->localName === 'propname') {
                $mode = PropfindMode::PROPNAME;
            } elseif ($child->localName === 'allprop') {
                $mode = PropfindMode::ALLPROP;
            }
        }

        return new PropfindRequest($mode, $properties);
    }

    /**
     * Parst eine REPORT-Anfrage in einen typisierten Report.
     */
    public function parseReport(string $body): ReportRequest
    {
        if (trim($body) === '') {
            throw new DavException(400, null, 'REPORT-Body fehlt.');
        }
        $root = $this->loadRoot($body);
        $namespace = $root->namespaceURI ?? '';
        $local = $root->localName;
        if ($namespace === DavNamespaces::CALDAV && $local === 'calendar-query') {
            return $this->parseCalendarQuery($root);
        }
        if ($namespace === DavNamespaces::CALDAV && $local === 'calendar-multiget') {
            return $this->parseCalendarMultiget($root);
        }
        if ($namespace === DavNamespaces::DAV && $local === 'sync-collection') {
            return $this->parseSyncCollection($root);
        }

        throw new DavException(403, '{DAV:}supported-report', 'REPORT wird nicht unterstützt.');
    }

    /**
     * Parst eine calendar-query inklusive Eigenschaften und Filter.
     */
    private function parseCalendarQuery(DOMElement $root): ReportRequest
    {
        $properties = $this->reportProperties($root);
        $filter = null;
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI !== DavNamespaces::CALDAV || $child->localName !== 'filter') {
                continue;
            }
            $filter = $this->parseFilter($child);
        }

        return new ReportRequest(DavReportType::CALENDAR_QUERY, $properties, filter: $filter);
    }

    /**
     * Parst eine calendar-multiget inklusive angeforderter HREFs.
     */
    private function parseCalendarMultiget(DOMElement $root): ReportRequest
    {
        $properties = $this->reportProperties($root);
        $hrefs = [];
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI === DavNamespaces::DAV && $child->localName === 'href') {
                $href = trim($child->textContent);
                if ($href !== '') {
                    $hrefs[] = $href;
                }
            }
        }

        return new ReportRequest(DavReportType::CALENDAR_MULTIGET, $properties, $hrefs);
    }

    /**
     * Parst eine sync-collection-Anfrage.
     */
    private function parseSyncCollection(DOMElement $root): ReportRequest
    {
        $properties = $this->reportProperties($root);
        $syncToken = null;
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI !== DavNamespaces::DAV) {
                continue;
            }
            if ($child->localName === 'sync-token') {
                $value = trim($child->textContent);
                $syncToken = $value === '' ? null : $value;
            } elseif ($child->localName === 'sync-level' && trim($child->textContent) !== '1') {
                throw new DavException(403, '{DAV:}sync-traversal-supported', 'Nur sync-level 1 wird unterstützt.');
            }
        }

        return new ReportRequest(DavReportType::SYNC_COLLECTION, $properties, syncToken: $syncToken);
    }

    /**
     * Liest die angeforderte Eigenschaftsliste eines Reports.
     *
     * @return list<DavPropertyName>
     */
    private function reportProperties(DOMElement $root): array
    {
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI === DavNamespaces::DAV && $child->localName === 'prop') {
                return $this->propertyNames($child);
            }
        }

        return [new DavPropertyName(DavNamespaces::DAV, 'getetag')];
    }

    /**
     * Parst einen CalDAV-Filter mit Komponenten- und Zeitraumfilter.
     */
    private function parseFilter(DOMElement $filter): DavCalendarFilter
    {
        $component = null;
        $start = null;
        $end = null;
        $sawCompFilter = false;
        foreach ($this->childElements($filter) as $child) {
            if ($child->namespaceURI !== DavNamespaces::CALDAV || $child->localName !== 'comp-filter') {
                throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
            }
            $sawCompFilter = true;
            $name = $child->getAttribute('name');
            if ($name === 'VCALENDAR') {
                foreach ($this->childElements($child) as $nested) {
                    if ($nested->namespaceURI !== DavNamespaces::CALDAV) {
                        continue;
                    }
                    if ($nested->localName === 'comp-filter') {
                        $nestedName = $nested->getAttribute('name');
                        if ($nestedName === 'VEVENT') {
                            $component = 'VEVENT';
                        } elseif ($nestedName === 'VCALENDAR' || $nestedName === '') {
                            continue;
                        } else {
                            throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Komponentenfilter wird nicht unterstützt.');
                        }
                        [$nestedStart, $nestedEnd] = $this->timeRange($nested);
                        $start = $nestedStart ?? $start;
                        $end = $nestedEnd ?? $end;
                    } elseif ($nested->localName === 'time-range') {
                        [$nestedStart, $nestedEnd] = $this->timeRange($child);
                        $start = $nestedStart ?? $start;
                        $end = $nestedEnd ?? $end;
                    } else {
                        throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
                    }
                }
            } else {
                throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
            }
        }
        if (! $sawCompFilter) {
            throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
        }

        return new DavCalendarFilter($component, $start, $end);
    }

    /**
     * Liest eine optionale time-range aus einem Komponentenfilter.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function timeRange(DOMElement $component): array
    {
        $start = null;
        $end = null;
        foreach ($this->childElements($component) as $child) {
            if ($child->namespaceURI !== DavNamespaces::CALDAV || $child->localName !== 'time-range') {
                continue;
            }
            $start = $this->parseDate($child->getAttribute('start'));
            $end = $this->parseDate($child->getAttribute('end'));
        }

        return [$start, $end];
    }

    /**
     * Parst ein iCalendar-Datum aus einem Filterattribut.
     */
    private function parseDate(string $value): ?CarbonImmutable
    {
        if ($value === '') {
            return null;
        }
        $formats = ['Ymd\THis\Z', 'Ymd\THis', 'Ymd'];
        foreach ($formats as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $value, 'UTC');
                if ($date instanceof CarbonImmutable && $date->format($format) === $value) {
                    return $date;
                }
            } catch (\Throwable) {
                continue;
            }
        }
        throw new DavException(400, null, 'Ungültiges Zeitraumdatum im Filter.');
    }

    /**
     * Liest Eigenschaftsnamen aus einem `<d:prop>`-Element.
     *
     * @return list<DavPropertyName>
     */
    private function propertyNames(DOMElement $prop): array
    {
        $names = [];
        foreach ($this->childElements($prop) as $child) {
            $namespace = $child->namespaceURI;
            if (! is_string($namespace) || $namespace === '') {
                $namespace = DavNamespaces::DAV;
            }
            $localName = $child->localName;
            if (! is_string($localName) || $localName === '') {
                continue;
            }
            $names[] = new DavPropertyName($namespace, $localName);
        }

        return $names;
    }

    /**
     * Lädt eine XML-Anfrage sicher ohne DTD, Entitäten oder Netzwerkzugriffe.
     */
    private function loadRoot(string $body): DOMElement
    {
        $maxBytes = config('caldav.max_xml_bytes', 262144);
        $limit = is_numeric($maxBytes) ? (int) $maxBytes : 262144;
        if (strlen($body) > $limit) {
            throw new DavException(413, null, 'XML-Anfrage ist zu groß.');
        }
        if (preg_match('/<!(?:DOCTYPE|ENTITY)\b/i', $body) === 1) {
            throw new DavException(400, null, 'DTD und Entitäten sind nicht erlaubt.');
        }
        $document = new DOMDocument;
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $document->validateOnParse = false;
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadXML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        if (! $loaded || $document->documentElement === null || $document->doctype !== null) {
            throw new DavException(400, null, 'XML ist nicht wohlgeformt.');
        }

        return $document->documentElement;
    }

    /**
     * Liefert die direkten Kindelemente eines Knotens.
     *
     * @return list<DOMElement>
     */
    private function childElements(DOMElement $element): array
    {
        $children = [];
        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMElement) {
                $children[] = $node;
            }
        }

        return $children;
    }
}
