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
                $properties = [];
            } elseif ($child->localName === 'allprop') {
                $mode = PropfindMode::ALLPROP;
                $properties = [];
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
        $selection = $this->reportSelection($root);
        $filter = null;
        $filterCount = 0;
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI === DavNamespaces::CALDAV && $child->localName === 'filter') {
                $filterCount++;
                if ($filterCount > 1) {
                    throw new DavException(400, null, 'Mehrere Filter sind unzulässig.');
                }
                $filter = $this->parseFilter($child);
            }
        }

        return new ReportRequest(
            DavReportType::CALENDAR_QUERY,
            $selection['properties'],
            filter: $filter,
            mode: $selection['mode'],
        );
    }

    /**
     * Parst eine calendar-multiget inklusive angeforderter HREFs.
     */
    private function parseCalendarMultiget(DOMElement $root): ReportRequest
    {
        $selection = $this->reportSelection($root);
        $hrefs = [];
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI === DavNamespaces::DAV && $child->localName === 'href') {
                $href = trim($child->textContent);
                if ($href !== '') {
                    $hrefs[] = $href;
                }
            }
        }

        return new ReportRequest(
            DavReportType::CALENDAR_MULTIGET,
            $selection['properties'],
            $hrefs,
            mode: $selection['mode'],
        );
    }

    /**
     * Parst eine sync-collection-Anfrage.
     */
    private function parseSyncCollection(DOMElement $root): ReportRequest
    {
        $selection = $this->reportSelection($root);
        $syncToken = null;
        $limit = null;
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI !== DavNamespaces::DAV) {
                continue;
            }
            if ($child->localName === 'sync-token') {
                $value = trim($child->textContent);
                $syncToken = $value === '' ? null : $value;
            } elseif ($child->localName === 'sync-level') {
                $level = trim($child->textContent);
                if ($level !== '1') {
                    throw new DavException(403, '{DAV:}sync-traversal-supported', 'Nur sync-level 1 wird unterstützt.');
                }
            } elseif ($child->localName === 'limit') {
                $limit = $this->parseLimit($child);
            }
        }

        return new ReportRequest(
            DavReportType::SYNC_COLLECTION,
            $selection['properties'],
            syncToken: $syncToken,
            mode: $selection['mode'],
            limit: $limit,
        );
    }

    /**
     * Liest die Eigenschaftsauswahl eines Reports.
     *
     * @return array{mode: PropfindMode, properties: list<DavPropertyName>}
     */
    private function reportSelection(DOMElement $root): array
    {
        $mode = PropfindMode::PROPS;
        $properties = [new DavPropertyName(DavNamespaces::DAV, 'getetag')];
        foreach ($this->childElements($root) as $child) {
            if ($child->namespaceURI !== DavNamespaces::DAV) {
                continue;
            }
            if ($child->localName === 'prop') {
                $mode = PropfindMode::PROPS;
                $properties = $this->propertyNames($child);
            } elseif ($child->localName === 'allprop') {
                $mode = PropfindMode::ALLPROP;
                $properties = [];
            } elseif ($child->localName === 'propname') {
                $mode = PropfindMode::PROPNAME;
                $properties = [];
            }
        }

        return ['mode' => $mode, 'properties' => $properties];
    }

    /**
     * Liest die optionale Ergebnisbegrenzung eines sync-collection-Reports.
     */
    private function parseLimit(DOMElement $limit): int
    {
        $value = null;
        foreach ($this->childElements($limit) as $child) {
            if ($child->namespaceURI !== DavNamespaces::DAV || $child->localName !== 'nresults') {
                continue;
            }
            $raw = trim($child->textContent);
            if ($raw === '' || ! ctype_digit($raw) || (int) $raw < 1) {
                throw new DavException(400, null, 'Ungültige Ergebnisbegrenzung.');
            }
            $value = (int) $raw;
        }
        if ($value === null) {
            throw new DavException(400, null, 'Ungültige Ergebnisbegrenzung.');
        }

        return $value;
    }

    /**
     * Parst einen CalDAV-Filter mit Komponenten- und Zeitraumfilter.
     */
    private function parseFilter(DOMElement $filter): DavCalendarFilter
    {
        $component = null;
        $start = null;
        $end = null;
        $found = false;
        foreach ($this->childElements($filter) as $child) {
            if ($child->namespaceURI !== DavNamespaces::CALDAV || $child->localName !== 'comp-filter') {
                throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
            }
            if ($found) {
                throw new DavException(400, null, 'Mehrere Komponentenfilter sind unzulässig.');
            }
            $found = true;
            if ($child->getAttribute('name') !== 'VCALENDAR') {
                throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
            }
            foreach ($this->childElements($child) as $nested) {
                if ($nested->namespaceURI !== DavNamespaces::CALDAV) {
                    throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
                }
                if ($nested->localName === 'comp-filter') {
                    if ($nested->getAttribute('name') !== 'VEVENT') {
                        throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Komponentenfilter wird nicht unterstützt.');
                    }
                    $component = 'VEVENT';
                    [$nestedStart, $nestedEnd] = $this->parseComponentFilter($nested);
                    $start = $nestedStart ?? $start;
                    $end = $nestedEnd ?? $end;
                } elseif ($nested->localName === 'time-range') {
                    [$nestedStart, $nestedEnd] = $this->parseTimeRange($nested);
                    $start = $nestedStart ?? $start;
                    $end = $nestedEnd ?? $end;
                } else {
                    throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
                }
            }
        }
        if (! $found) {
            throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
        }
        if ($start !== null && $end !== null && $end <= $start) {
            throw new DavException(400, null, 'Ungültiger Zeitraum im Filter.');
        }

        return new DavCalendarFilter($component, $start, $end);
    }

    /**
     * Parst die zulässigen Kindelemente eines VEVENT-Komponentenfilters.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function parseComponentFilter(DOMElement $component): array
    {
        $start = null;
        $end = null;
        $sawTimeRange = false;
        foreach ($this->childElements($component) as $child) {
            if ($child->namespaceURI !== DavNamespaces::CALDAV || $child->localName !== 'time-range') {
                throw new DavException(403, '{'.DavNamespaces::CALDAV.'}supported-filter', 'Filter wird nicht unterstützt.');
            }
            if ($sawTimeRange) {
                throw new DavException(400, null, 'Mehrere Zeitraumfilter sind unzulässig.');
            }
            $sawTimeRange = true;
            [$start, $end] = $this->parseTimeRange($child);
        }
        if ($start !== null && $end !== null && $end <= $start) {
            throw new DavException(400, null, 'Ungültiger Zeitraum im Filter.');
        }

        return [$start, $end];
    }

    /**
     * Parst Anfang und Ende eines CALDAV:time-range-Elements.
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function parseTimeRange(DOMElement $range): array
    {
        $startValue = trim($range->getAttribute('start'));
        $endValue = trim($range->getAttribute('end'));
        if ($startValue === '' && $endValue === '') {
            throw new DavException(400, null, 'Zeitraumfilter benötigt start oder end.');
        }
        $start = $this->parseDate($startValue);
        $end = $this->parseDate($endValue);
        if ($start !== null && $end !== null && $end <= $start) {
            throw new DavException(400, null, 'Ungültiger Zeitraum im Filter.');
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
        if (! $loaded || ! $document->documentElement instanceof DOMElement || $document->doctype !== null) {
            throw new DavException(400, null, 'XML ist nicht wohlgeformt.');
        }
        $this->enforceComplexityLimits($document->documentElement);

        return $document->documentElement;
    }

    /**
     * Begrenzt Tiefe und Elementanzahl eines XML-Dokuments.
     */
    private function enforceComplexityLimits(DOMElement $root): void
    {
        $maxNodes = config('caldav.max_xml_nodes', 2000);
        $nodeLimit = is_numeric($maxNodes) ? max(1, (int) $maxNodes) : 2000;
        $maxDepth = config('caldav.max_xml_depth', 32);
        $depthLimit = is_numeric($maxDepth) ? max(1, (int) $maxDepth) : 32;
        /** @var list<array{0: DOMElement, 1: int}> $stack */
        $stack = [[$root, 1]];
        $count = 0;
        while ($stack !== []) {
            $item = array_pop($stack);
            $count++;
            if ($count > $nodeLimit || $item[1] > $depthLimit) {
                throw new DavException(413, null, 'XML-Anfrage ist zu komplex.');
            }
            foreach ($item[0]->childNodes as $node) {
                if ($node instanceof DOMElement) {
                    $stack[] = [$node, $item[1] + 1];
                }
            }
        }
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
