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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\FileFormats;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use RuntimeException;

/** ODP document format writer. */
class ODP extends AbstractZIPBasedFileFormat
{
    /**
     * Apply a workaround for slide names in PowerPoint
     *
     * This is necessary to fix a bug in the current version of PHPPresentation, where slide names are
     * not written to the presentation file.
     *
     * @param  array<array-key, string>  $slideNames  Slide names keyed by slide index
     * @return void
     */
    public function applySlideNameFix(array $slideNames) {}

    /**
     * @param  string  $basPath  Basic macro path.
     */
    public function injectBasicMacroFromBas(
        string $basPath
    ): void {
        if (! is_file($basPath)) {
            throw new RuntimeException("BAS file not found: {$basPath}");
        }

        $basicCode = file_get_contents($basPath);
        if ($basicCode === false || trim($basicCode) === '') {
            throw new RuntimeException("BAS file empty/unreadable: {$basPath}");
        }
        // Convert to valid UTF-8 (ODF expects UTF-8)
        $enc = mb_detect_encoding($basicCode, ['UTF-8', 'Windows-1252', 'ISO-8859-1'], true) ?: 'Windows-1252';
        $converted = mb_convert_encoding($basicCode, 'UTF-8', $enc);
        if ($converted === false) {
            throw new RuntimeException("BAS file conversion failed: {$basPath}");
        }
        // Remove any remaining invalid sequences (belt + suspenders)
        $converted = iconv('UTF-8', 'UTF-8//IGNORE', $converted);
        if ($converted === false) {
            throw new RuntimeException("BAS file conversion failed: {$basPath}");
        }
        $basicCode = preg_replace('/^\xEF\xBB\xBF/', '', $converted) ?? $converted;
        if (! mb_check_encoding($basicCode, 'UTF-8')) {
            throw new RuntimeException('LoopListener.xml not valid UTF-8');
        }

        $moduleName = pathinfo($basPath, PATHINFO_FILENAME);
        if ($moduleName === '') {
            throw new RuntimeException("BAS file has no filename: {$basPath}");
        }
        $libraryName = 'Pfarrplaner';

        $this->zip->open($this->documentFilePath);

        // 1) Write XBA module
        $xbaPath = "Basic/{$libraryName}/{$moduleName}.xba";
        $this->zipWriteString($xbaPath, $this->buildXba($moduleName, $basicCode));

        // 2) Write library index (script.xlb)
        $xlbPath = "Basic/{$libraryName}/script-lb.xml";
        $this->zipWriteString($xlbPath, $this->buildScriptXlb($libraryName, [$moduleName]));

        // 3) Write libraries index (script.xlb)
        $xlcPath = 'Basic/script-lc.xml';
        $this->zipWriteString($xlcPath, $this->buildScriptLc([$libraryName]));

        // 4) Ensure manifest contains entries for our new files
        $this->ensureManifestEntries([
            'Basic/' => 'application/vnd.sun.star.basic-library',
            'Basic/script-lc.xml' => 'application/vnd.sun.star.basic-library',
            "Basic/{$libraryName}/" => 'application/vnd.sun.star.basic-library',
            "Basic/{$libraryName}/script-lb.xml" => 'application/vnd.sun.star.basic-library',
            "Basic/{$libraryName}/{$moduleName}.xba" => 'application/vnd.sun.star.basic',
        ]);

        $this->zip->close();
        $this->registerContentXmlEvent('dom:load',
            'vnd.sun.star.script:Pfarrplaner.LoopListener.StartWatchdog?language=Basic&location=document');
    }

    /**
     * @param  string  $moduleName  Module name.\n     * @param  string  $basicCode  Basic source code.\n     * @return string
     */
    private function buildXba(string $moduleName, string $basicCode): string
    {
        // Normalize line endings (LO is tolerant, but consistent is nice)
        $basicCode = str_replace(["\r\n", "\r"], "\n", $basicCode);

        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;

        $SCRIPT_NS = 'http://openoffice.org/2000/script';

        // Optional, aber in echten .xba-Dateien üblich:
        $doctype = $doc->implementation->createDocumentType(
            'script:module',
            '-//OpenOffice.org//DTD OfficeDocument 1.0//EN',
            'module.dtd'
        );
        $doc->appendChild($doctype);

        // <script:module ...>
        $module = $doc->createElementNS($SCRIPT_NS, 'script:module');
        $doc->appendChild($module);

        // Namespaced attributes (WICHTIG)
        $module->setAttributeNS($SCRIPT_NS, 'script:name', $moduleName);
        $module->setAttributeNS($SCRIPT_NS, 'script:language', 'StarBasic');

        // Inhalt als Text (wie in echten .xba; kein CDATA nötig)
        $module->appendChild($doc->createTextNode("\n".$basicCode."\n"));

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Failed to generate Basic module XML');
        }

        return $xml;
    }

    /**
     * @param  list<string>  $moduleNames  Names of the Basic modules to register
     */
    private function buildScriptXlb(string $libraryName, array $moduleNames): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;

        $LIB_NS = 'http://openoffice.org/2000/library';

        // <library:library ...>
        $lib = $doc->createElementNS($LIB_NS, 'library:library');
        $doc->appendChild($lib);

        // Attributes are in the same namespace (matches LO output style)
        $lib->setAttributeNS($LIB_NS, 'library:name', $libraryName);
        $lib->setAttributeNS($LIB_NS, 'library:readonly', 'false');
        $lib->setAttributeNS($LIB_NS, 'library:passwordprotected', 'false');

        // <library:element library:name="Module1"/>
        foreach ($moduleNames as $m) {
            $m = (string) $m;
            if ($m === '') {
                continue;
            }

            $el = $doc->createElementNS($LIB_NS, 'library:element');
            $el->setAttributeNS($LIB_NS, 'library:name', $m);
            $lib->appendChild($el);
        }

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Failed to generate Basic library XML');
        }

        return $xml;
    }

    /**
     * @param  list<string>  $libraryNames  Names of the Basic libraries to register
     *
     * @throws \DOMException
     */
    private function buildScriptLc(array $libraryNames): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;

        $LIB_NS = 'http://openoffice.org/2000/library';
        $XLINK = 'http://www.w3.org/1999/xlink';

        // Root is a "library container" index. LO uses library:libraries in many cases.
        $root = $doc->createElementNS($LIB_NS, 'library:libraries');
        $doc->appendChild($root);

        // Needed attributes commonly present
        $root->setAttributeNS($XLINK, 'xlink:type', 'simple');

        foreach ($libraryNames as $name) {
            $name = (string) $name;
            if ($name === '') {
                continue;
            }

            $entry = $doc->createElementNS($LIB_NS, 'library:library');
            $entry->setAttributeNS($LIB_NS, 'library:name', $name);
            $entry->setAttributeNS($LIB_NS, 'library:link', 'false');
            $entry->setAttributeNS($LIB_NS, 'library:readonly', 'false');
            $entry->setAttributeNS($LIB_NS, 'library:passwordprotected', 'false');

            $root->appendChild($entry);
        }

        $xml = $doc->saveXML();
        if ($xml === false) {
            throw new RuntimeException('Failed to generate Basic library container XML');
        }

        return $xml;
    }

    /**
     * Evaluate an XPath expression and return the matching DOM nodes.
     *
     * A failed query yields no nodes; namespace nodes are skipped because they
     * are not DOMNode instances and cannot be used with the DOM APIs below.
     *
     * @param  DOMXPath  $xpath  XPath evaluator bound to the document
     * @param  string  $expression  XPath expression to evaluate
     * @param  DOMNode|null  $contextNode  Context node for relative expressions
     * @return list<DOMNode> Matching DOM nodes in document order
     */
    private function queryNodes(DOMXPath $xpath, string $expression, ?DOMNode $contextNode = null): array
    {
        $result = $xpath->query($expression, $contextNode);
        if ($result === false) {
            return [];
        }

        $nodes = [];
        foreach ($result as $node) {
            if ($node instanceof DOMNode) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * Evaluate an XPath expression and return its first matching DOM node.
     *
     * @param  DOMXPath  $xpath  XPath evaluator bound to the document
     * @param  string  $expression  XPath expression to evaluate
     * @param  DOMNode|null  $contextNode  Context node for relative expressions
     * @return DOMNode|null First matching DOM node, or null if there is none
     */
    private function queryFirstNode(DOMXPath $xpath, string $expression, ?DOMNode $contextNode = null): ?DOMNode
    {
        return $this->queryNodes($xpath, $expression, $contextNode)[0] ?? null;
    }

    /**
     * Require the root element of META-INF/manifest.xml.
     *
     * This check lives outside the patching closure because RuntimeException is
     * a checked exception that cannot be declared on a callable.
     */
    private function requireManifestRoot(DOMDocument $doc): DOMElement
    {
        $root = $doc->documentElement;
        if (! $root instanceof DOMElement) {
            throw new RuntimeException('Invalid manifest.xml (no root)');
        }

        return $root;
    }

    /**
     * Create a complete manifest file-entry element with its two attributes.
     *
     * DOMElement creation and attribute assignment may raise DOMException;
     * keeping them here avoids checked exceptions inside patching closures.
     */
    private function createManifestEntry(DOMDocument $doc, string $fullPath, string $mediaType): DOMElement
    {
        $entry = $doc->createElementNS(
            'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0',
            'manifest:file-entry'
        );
        if (! $entry instanceof DOMElement) {
            throw new RuntimeException('Failed to create manifest file-entry');
        }
        $entry->setAttributeNS(
            'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0',
            'manifest:full-path',
            $fullPath
        );
        $entry->setAttributeNS(
            'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0',
            'manifest:media-type',
            $mediaType
        );

        return $entry;
    }

    /**
     * Ensure META-INF/manifest.xml contains file-entry elements for given paths.
     *
     * @param  array<string,string>  $pathsToMediaTypes
     */
    private function ensureManifestEntries(array $pathsToMediaTypes): void
    {
        $this->patchXMLFile('META-INF/manifest.xml', function (DOMDocument $doc) use ($pathsToMediaTypes) {
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('manifest', 'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0');

            $root = $this->requireManifestRoot($doc);

            // Collect existing full-path entries
            $existing = [];
            foreach ($this->queryNodes($xp, '//manifest:file-entry') as $node) {
                if (! $node instanceof DOMElement) {
                    continue;
                }
                $fullPath = $node->getAttributeNS(
                    'urn:oasis:names:tc:opendocument:xmlns:manifest:1.0',
                    'full-path'
                );
                if ($fullPath !== '') {
                    $existing[$fullPath] = true;
                }
            }

            foreach ($pathsToMediaTypes as $fullPath => $mediaType) {
                if (isset($existing[$fullPath])) {
                    continue;
                }

                $root->appendChild($this->createManifestEntry($doc, $fullPath, $mediaType));
            }
        });
    }

    /**
     * Require the office:document-content root element of content.xml.
     *
     * The validation throws a checked exception, therefore it is performed
     * outside the closure that patches the document.
     */
    private function requireOfficeContentRoot(DOMDocument $doc, string $officeNamespace): DOMElement
    {
        $root = $doc->documentElement;
        if ($root === null || $root->namespaceURI !== $officeNamespace || $root->localName !== 'document-content') {
            throw new RuntimeException('content.xml: unexpected root element');
        }

        return $root;
    }

    /**
     * Create a namespaced element for content.xml patching.
     *
     * DOMElement creation may raise DOMException; this helper keeps that
     * checked exception out of the patching closures.
     */
    private function createContentElement(
        DOMDocument $doc,
        string $namespace,
        string $qualifiedName,
        string $errorMessage
    ): DOMElement {
        $element = $doc->createElementNS($namespace, $qualifiedName);
        if (! $element instanceof DOMElement) {
            throw new RuntimeException($errorMessage);
        }

        return $element;
    }

    /**
     * Set a namespaced attribute on a content.xml element.
     *
     * Attribute assignment may raise DOMException, so it is wrapped here
     * instead of being called directly from a patching closure.
     */
    private function setContentAttribute(
        DOMElement $element,
        string $namespace,
        string $qualifiedName,
        string $value
    ): void {
        $element->setAttributeNS($namespace, $qualifiedName, $value);
    }

    /**
     * @param  string  $odfEventName  ODF event name.
     * @param  string  $macroUrl  Macro URL.
     */
    public function registerContentXmlEvent(string $odfEventName, string $macroUrl): void
    {
        $this->zip->open($this->documentFilePath);

        $this->patchXMLFile('content.xml', function (DOMDocument $doc) use ($odfEventName, $macroUrl) {
            $OFFICE_NS = 'urn:oasis:names:tc:opendocument:xmlns:office:1.0';
            $SCRIPT_NS = 'urn:oasis:names:tc:opendocument:xmlns:script:1.0';
            $XLINK_NS = 'http://www.w3.org/1999/xlink';

            $xp = new DOMXPath($doc);
            $xp->registerNamespace('office', $OFFICE_NS);
            $xp->registerNamespace('script', $SCRIPT_NS);
            $xp->registerNamespace('xlink', $XLINK_NS);

            // Root <office:document-content>
            $root = $this->requireOfficeContentRoot($doc, $OFFICE_NS);

            // <office:scripts> (direct child of root)
            $scripts = $this->queryFirstNode($xp, '/office:document-content/office:scripts');
            if (! $scripts instanceof DOMNode) {
                $scripts = $this->createContentElement(
                    $doc,
                    $OFFICE_NS,
                    'office:scripts',
                    'content.xml: could not create office:scripts'
                );

                // Insert scripts early (before office:body if possible)
                $body = $this->queryFirstNode($xp, '/office:document-content/office:body');
                if ($body instanceof DOMNode) {
                    $root->insertBefore($scripts, $body);
                } else {
                    $root->appendChild($scripts);
                }
            }

            // <office:event-listeners>
            $listeners = $this->queryFirstNode($xp, './office:event-listeners', $scripts);
            if (! $listeners instanceof DOMNode) {
                $listeners = $this->createContentElement(
                    $doc,
                    $OFFICE_NS,
                    'office:event-listeners',
                    'content.xml: could not create office:event-listeners'
                );
                $scripts->appendChild($listeners);
            }

            // Find existing listener for this event name
            $query = './script:event-listener[@script:event-name="'.htmlspecialchars($odfEventName, ENT_QUOTES | ENT_XML1).'"]';
            $existingListener = $this->queryFirstNode($xp, $query, $listeners);

            if ($existingListener instanceof DOMElement) {
                $listener = $existingListener;
            } else {
                $listener = $this->createContentElement(
                    $doc,
                    $SCRIPT_NS,
                    'script:event-listener',
                    'content.xml: invalid script event listener'
                );
                $listeners->appendChild($listener);
            }

            // Set attributes like in your known-good file
            $this->setContentAttribute($listener, $SCRIPT_NS, 'script:language', 'ooo:script');
            $this->setContentAttribute($listener, $SCRIPT_NS, 'script:event-name', $odfEventName);

            $this->setContentAttribute($listener, $XLINK_NS, 'xlink:href', $macroUrl);
            $this->setContentAttribute($listener, $XLINK_NS, 'xlink:type', 'simple');
        });

        $this->zip->close();
    }

    /**
     * Preserve the title-slide overlay transparency lost by PHPPresentation's ODP writer.
     */
    public function applyTitleSlideTransparencyFix(): void
    {
        $this->zip->open($this->documentFilePath);

        $this->patchXMLFile('content.xml', function (DOMDocument $doc) {
            $drawNamespace = 'urn:oasis:names:tc:opendocument:xmlns:drawing:1.0';
            $styleNamespace = 'urn:oasis:names:tc:opendocument:xmlns:style:1.0';
            $svgNamespace = 'urn:oasis:names:tc:opendocument:xmlns:svg-compatible:1.0';

            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('draw', $drawNamespace);
            $xpath->registerNamespace('style', $styleNamespace);
            $xpath->registerNamespace('svg', $svgNamespace);

            foreach ($this->queryNodes($xpath, '//draw:frame[@svg:y]') as $frame) {
                if (! $frame instanceof DOMElement) {
                    continue;
                }
                $y = (float) str_replace('cm', '', $frame->getAttributeNS($svgNamespace, 'y'));
                if (abs($y - 10.61) > 0.01) {
                    continue;
                }

                $styleName = $frame->getAttributeNS($drawNamespace, 'style-name');
                if ($styleName === '') {
                    continue;
                }

                $style = null;
                foreach ($this->queryNodes($xpath, '//style:style') as $candidate) {
                    if ($candidate instanceof DOMElement
                        && $candidate->getAttributeNS($styleNamespace, 'name') === $styleName) {
                        $style = $candidate;
                        break;
                    }
                }
                if (! $style instanceof DOMElement) {
                    continue;
                }

                $graphicProperties = $this->queryFirstNode($xpath, './style:graphic-properties', $style);
                if (! $graphicProperties instanceof DOMElement) {
                    continue;
                }

                $this->setContentAttribute($graphicProperties, $drawNamespace, 'draw:opacity', '85%');
            }
        });

        $this->zip->close();
    }

    /**
     * Decode HTML entities in ODP body text so LibreOffice shows Unicode characters instead of entity strings.
     */
    public function applyTextEntityDecodingFix(): void
    {
        $this->zip->open($this->documentFilePath);

        $this->patchXMLFile('content.xml', function (DOMDocument $doc) {
            $xpath = new DOMXPath($doc);
            $xpath->registerNamespace('office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0');

            foreach ($this->queryNodes($xpath, '/office:document-content/office:body//text()') as $textNode) {
                $decodedText = html_entity_decode($textNode->textContent, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if ($decodedText !== $textNode->textContent) {
                    $textNode->nodeValue = $decodedText;
                }
            }
        });

        $this->zip->close();
    }
}
