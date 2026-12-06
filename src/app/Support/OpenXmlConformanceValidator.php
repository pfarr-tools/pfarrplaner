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

namespace App\Support;

use DOMDocument;
use DOMElement;
use finfo;
use ZipArchive;

/**
 * Pragmatische Konformitätsprüfung der von Pfarrplaner erzeugten Office-Pakete.
 *
 * Geprüft werden ZIP-Lesbarkeit, XML-Wohlgeformtheit aller XML-Parts,
 * Pflichtbestandteile, vollständige Content-Types ohne leere Extension,
 * existierende Relationships-Ziele, Bildendungen und Makro-Parts. Dies ist
 * keine ECMA-376-XSD-Zertifizierung: Schemata, Styles und die Darstellung in
 * Microsoft Office werden nicht geprüft. Die Grenzen sind in
 * docs/superpowers/specs/2026-12-01-dokumentenvalidierung.md dokumentiert.
 */
class OpenXmlConformanceValidator
{
    /** @var string Dokumenttyp für Word-Pakete. */
    public const TYPE_DOCX = 'docx';

    /** @var string Dokumenttyp für Excel-Pakete. */
    public const TYPE_XLSX = 'xlsx';

    /** @var string Dokumenttyp für PowerPoint-Pakete. */
    public const TYPE_PPTX = 'pptx';

    /** @var array<string, list<string>> Pflichtbestandteile je Pakettyp. */
    private const REQUIRED_PARTS = [
        self::TYPE_DOCX => ['[Content_Types].xml', '_rels/.rels', 'word/document.xml'],
        self::TYPE_XLSX => ['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml'],
        self::TYPE_PPTX => ['[Content_Types].xml', '_rels/.rels', 'ppt/presentation.xml'],
    ];

    /** @var array<string, string> Erwartete Endung je erkanntem Bild-MIME-Typ. */
    private const IMAGE_EXTENSIONS = [
        'image/bmp' => 'bmp',
        'image/gif' => 'gif',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/svg+xml' => 'svg',
        'image/tiff' => 'tif',
        'image/x-ms-bmp' => 'bmp',
    ];

    /** @var string MIME-Typ des VBA-Projekt-Parts. */
    private const VBA_CONTENT_TYPE = 'application/vnd.ms-office.vbaProject';

    /**
     * Prüft ein Office-Paket und liefert eine Liste lesbarer Befunde.
     *
     * @param  string  $path  Pfad zur DOCX-, XLSX- oder PPTX-Datei.
     * @param  string|null  $packageType  Pakettyp; ohne Angabe wird er aus Endung und Content-Types ermittelt.
     * @return list<string> Befunde; eine leere Liste bedeutet „geprüft ohne Befund“.
     */
    public function validate(string $path, ?string $packageType = null): array
    {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            return ['Office-Paket konnte nicht als ZIP-Archiv geöffnet werden: '.$path];
        }

        try {
            $entries = $this->entries($archive);
            $type = $packageType ?? $this->detectType($archive, $entries);
            $errors = [];
            $this->validateContentTypesOrder($entries, $errors);
            $this->validateRequiredParts($entries, $type, $errors);
            $contentTypes = $this->validateContentTypes($archive, $entries, $errors);
            $this->validateXmlParts($archive, $entries, $errors);
            $this->validateRelationships($archive, $entries, $errors);
            $this->validateMedia($archive, $entries, $errors);
            $this->validateMacroParts($contentTypes, $entries, $archive, $errors);

            return $errors;
        } finally {
            $archive->close();
        }
    }

    /**
     * Liefert die Dateieinträge des Archivs ohne Verzeichniseinträge.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @return list<string> Pfade der Dateieinträge.
     */
    private function entries(ZipArchive $archive): array
    {
        $entries = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            if (is_string($name) && $name !== '' && ! str_ends_with($name, '/')) {
                $entries[] = $name;
            }
        }

        return $entries;
    }

    /**
     * Ermittelt den Pakettyp aus der Dateiendung oder den Content-Types.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @return string|null Pakettyp oder null bei unbekanntem Format.
     */
    private function detectType(ZipArchive $archive, array $entries): ?string
    {
        $extension = strtolower(pathinfo((string) $archive->filename, PATHINFO_EXTENSION));
        if (in_array($extension, [self::TYPE_DOCX, self::TYPE_XLSX, 'pptx', 'pptm'], true)) {
            return $extension === 'pptm' ? self::TYPE_PPTX : $extension;
        }

        $contentTypes = $archive->getFromName('[Content_Types].xml');
        if (! is_string($contentTypes)) {
            return null;
        }
        foreach ([self::TYPE_DOCX => '/word/document.xml', self::TYPE_XLSX => '/xl/workbook.xml', self::TYPE_PPTX => '/ppt/presentation.xml'] as $type => $mainPart) {
            if (str_contains($contentTypes, $mainPart)) {
                return $type;
            }
        }
        if (in_array('xl/workbook.xml', $entries, true)) {
            return self::TYPE_XLSX;
        }

        return null;
    }

    /**
     * Prüft, dass der Content-Types-Stream der erste Part des Pakets ist.
     *
     * OPC verlangt, dass [Content_Types].xml vor allen anderen Parts steht;
     * PowerPoint meldet bei abweichender Reihenfolge Reparaturbedarf.
     *
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateContentTypesOrder(array $entries, array &$errors): void
    {
        if ($entries === []) {
            return;
        }
        if ($entries[0] !== '[Content_Types].xml') {
            $errors[] = '[Content_Types].xml ist nicht der erste Part des Office-Pakets';
        }
    }

    /**
     * Prüft die Pflichtbestandteile des jeweiligen Pakettyps.
     *
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  string|null  $type  Pakettyp.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateRequiredParts(array $entries, ?string $type, array &$errors): void
    {
        if ($type === null || ! isset(self::REQUIRED_PARTS[$type])) {
            $errors[] = 'Unbekannter Office-Pakettyp; Pflichtbestandteile nicht prüfbar';

            return;
        }
        foreach (self::REQUIRED_PARTS[$type] as $required) {
            if (! in_array($required, $entries, true)) {
                $errors[] = 'Pflichtbestandteil fehlt: '.$required;
            }
        }
        if ($type === self::TYPE_XLSX && $this->countMatching($entries, '#^xl/worksheets/sheet\d+\.xml$#') === 0) {
            $errors[] = 'XLSX enthält kein Arbeitsblatt';
        }
    }

    /**
     * Zählt Einträge, die einem regulären Ausdruck entsprechen.
     *
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  string  $pattern  Regulärer Ausdruck.
     * @return int Anzahl der Treffer.
     */
    private function countMatching(array $entries, string $pattern): int
    {
        $count = 0;
        foreach ($entries as $entry) {
            if (preg_match($pattern, $entry) === 1) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Prüft Vollständigkeit und Eindeutigkeit der Content-Types.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     * @return array{defaults: array<string, string>, overrides: array<string, string>} Geparste Content-Types.
     */
    private function validateContentTypes(ZipArchive $archive, array $entries, array &$errors): array
    {
        $result = ['defaults' => [], 'overrides' => []];
        $xml = $archive->getFromName('[Content_Types].xml');
        if (! is_string($xml)) {
            $errors[] = '[Content_Types].xml fehlt';

            return $result;
        }
        $document = $this->loadXml($xml, '[Content_Types].xml', $errors);
        if ($document === null) {
            return $result;
        }
        $root = $document->documentElement;
        if (! $root instanceof DOMElement || $root->localName !== 'Types') {
            $errors[] = '[Content_Types].xml hat kein <Types>-Wurzelelement';

            return $result;
        }

        foreach ($root->childNodes as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }
            if ($node->localName === 'Default') {
                $this->readDefault($node, $result['defaults'], $errors);
            } elseif ($node->localName === 'Override') {
                $this->readOverride($node, $result['overrides'], $errors);
            }
        }

        foreach ($result['overrides'] as $part => $contentType) {
            if (! in_array($part, $entries, true)) {
                $errors[] = 'Content-Type-Override verweist auf fehlenden Part: /'.$part;
            }
        }
        foreach ($entries as $entry) {
            if ($entry === '[Content_Types].xml' || isset($result['overrides'][$entry])) {
                continue;
            }
            $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if ($extension === '' || ! isset($result['defaults'][$extension])) {
                $errors[] = 'Kein Content-Type für Part: '.$entry;
            }
        }

        return $result;
    }

    /**
     * Liest ein Default-Element der Content-Types und meldet leere Attribute.
     *
     * @param  DOMElement  $node  Default-Element.
     * @param  array<string, string>  $defaults  Sammlung der gültigen Defaults.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function readDefault(DOMElement $node, array &$defaults, array &$errors): void
    {
        $extension = strtolower($node->getAttribute('Extension'));
        $contentType = $node->getAttribute('ContentType');
        if ($extension === '') {
            $errors[] = '[Content_Types].xml enthält ein Default mit leerem Extension-Attribut';

            return;
        }
        if ($contentType === '') {
            $errors[] = '[Content_Types].xml enthält ein Default ohne ContentType für '.$extension;

            return;
        }
        if (isset($defaults[$extension])) {
            $errors[] = '[Content_Types].xml enthält doppelten Default für '.$extension;
        }
        $defaults[$extension] = $contentType;
    }

    /**
     * Liest ein Override-Element der Content-Types und meldet ungültige Partnamen.
     *
     * @param  DOMElement  $node  Override-Element.
     * @param  array<string, string>  $overrides  Sammlung der gültigen Overrides.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function readOverride(DOMElement $node, array &$overrides, array &$errors): void
    {
        $part = $node->getAttribute('PartName');
        $contentType = $node->getAttribute('ContentType');
        if ($part === '' || ! str_starts_with($part, '/')) {
            $errors[] = '[Content_Types].xml enthält ein Override mit ungültigem PartName';

            return;
        }
        if ($contentType === '') {
            $errors[] = '[Content_Types].xml enthält ein Override ohne ContentType für '.$part;

            return;
        }
        $overrides[ltrim($part, '/')] = $contentType;
    }

    /**
     * Prüft alle XML-Parts des Pakets auf Wohlgeformtheit.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateXmlParts(ZipArchive $archive, array $entries, array &$errors): void
    {
        foreach ($entries as $entry) {
            if (! str_ends_with($entry, '.xml') && ! str_ends_with($entry, '.rels')) {
                continue;
            }
            $xml = $archive->getFromName($entry);
            if (! is_string($xml)) {
                $errors[] = 'XML-Part nicht lesbar: '.$entry;

                continue;
            }
            $this->loadXml($xml, $entry, $errors);
        }
    }

    /**
     * Parst XML mit LibXML-Fehlern und NONET, ohne externe Entitäten zu laden.
     *
     * @param  string  $xml  XML-Quelltext.
     * @param  string  $part  Partname für die Fehlermeldung.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     * @return DOMDocument|null Geparstes Dokument oder null bei Fehlern.
     */
    private function loadXml(string $xml, string $part, array &$errors): ?DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $document = new DOMDocument;
            $loaded = $document->loadXML($xml, LIBXML_NONET);
            foreach (libxml_get_errors() as $error) {
                $errors[] = $part.':'.$error->line.': '.trim($error->message);
            }
            if ($loaded !== true) {
                $errors[] = $part.': XML-Part ist nicht wohlgeformt';
            }

            return $loaded === true ? $document : null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /**
     * Prüft Relationships einschließlich eindeutiger IDs und vorhandener Ziele.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateRelationships(ZipArchive $archive, array $entries, array &$errors): void
    {
        foreach ($entries as $entry) {
            if (! str_ends_with($entry, '.rels')) {
                continue;
            }
            $xml = $archive->getFromName($entry);
            if (! is_string($xml)) {
                continue;
            }
            $document = $this->loadXml($xml, $entry, $errors);
            if ($document === null) {
                continue;
            }
            $root = $document->documentElement;
            if (! $root instanceof DOMElement || $root->localName !== 'Relationships') {
                $errors[] = $entry.': kein <Relationships>-Wurzelelement';

                continue;
            }
            $this->validateRelationshipNodes($root, $entry, $entries, $errors);
        }
    }

    /**
     * Prüft die Relationship-Elemente einer einzelnen .rels-Datei.
     *
     * @param  DOMElement  $root  Wurzelelement der .rels-Datei.
     * @param  string  $entry  Partname der .rels-Datei.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateRelationshipNodes(DOMElement $root, string $entry, array $entries, array &$errors): void
    {
        /** @var array<string, true> $ids */
        $ids = [];
        foreach ($root->childNodes as $node) {
            if (! $node instanceof DOMElement || $node->localName !== 'Relationship') {
                continue;
            }
            $id = $node->getAttribute('Id');
            if ($id === '') {
                $errors[] = $entry.': Relationship ohne Id';
            } elseif (isset($ids[$id])) {
                $errors[] = $entry.': doppelte Relationship-Id '.$id;
            }
            $ids[$id] = true;
            if ($node->getAttribute('Type') === '') {
                $errors[] = $entry.': Relationship '.$id.' ohne Type';
            }
            $target = $node->getAttribute('Target');
            if ($target === '') {
                $errors[] = $entry.': Relationship '.$id.' ohne Target';

                continue;
            }
            if ($node->getAttribute('TargetMode') === 'External') {
                continue;
            }
            $resolved = $this->resolveTarget($entry, $target);
            if ($resolved === null || ! $this->partExists($resolved, $entries)) {
                $errors[] = $entry.': Relationships-Ziel existiert nicht: '.$target;
            }
        }
    }

    /**
     * Löst ein Relationship-Ziel relativ zur .rels-Datei auf.
     *
     * @param  string  $relsPart  Pfad der .rels-Datei im Archiv.
     * @param  string  $target  Target-Attribut der Relationship.
     * @return string|null Aufgelöster Partpfad oder null bei unzulässigem Ziel.
     */
    private function resolveTarget(string $relsPart, string $target): ?string
    {
        $target = str_replace('\\', '/', $target);
        foreach (['#', '?'] as $separator) {
            $position = strpos($target, $separator);
            if ($position !== false) {
                $target = substr($target, 0, $position);
            }
        }
        $absolute = str_starts_with($target, '/');
        $segments = explode('/', ltrim($target, '/'));

        if ($absolute) {
            $parts = [];
        } else {
            $directory = dirname($relsPart);
            if ($directory === '_rels') {
                $base = '';
            } elseif (str_ends_with($directory, '/_rels')) {
                $base = substr($directory, 0, -6);
            } else {
                $base = $directory;
            }
            $parts = $base === '.' || $base === '' ? [] : explode('/', $base);
        }

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);

                continue;
            }
            $parts[] = $segment;
        }

        $resolved = rawurldecode(implode('/', $parts));

        return $resolved === '' ? null : $resolved;
    }

    /**
     * Prüft, ob ein Part existiert; OPC-Partnamen werden case-insensitive verglichen.
     *
     * @param  string  $part  Aufgelöster Partpfad.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @return bool Wahr, wenn der Part im Archiv vorhanden ist.
     */
    private function partExists(string $part, array $entries): bool
    {
        if (in_array($part, $entries, true)) {
            return true;
        }
        foreach ($entries as $entry) {
            if (strcasecmp($entry, $part) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft eingebettete Medien auf Endung und tatsächlichen MIME-Typ.
     *
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateMedia(ZipArchive $archive, array $entries, array &$errors): void
    {
        $detector = new finfo(FILEINFO_MIME_TYPE);
        foreach ($entries as $entry) {
            if (preg_match('#^(?:ppt|word|xl)/media/[^/]+$#', $entry) !== 1) {
                continue;
            }
            $contents = $archive->getFromName($entry);
            if (! is_string($contents)) {
                continue;
            }
            $mimeType = $detector->buffer($contents);
            if (! is_string($mimeType) || ! isset(self::IMAGE_EXTENSIONS[$mimeType])) {
                continue;
            }
            $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if ($extension !== self::IMAGE_EXTENSIONS[$mimeType]) {
                $errors[] = $entry.': Bildendung '.$extension.' passt nicht zu '.$mimeType;
            }
        }
    }

    /**
     * Prüft, dass ein VBA-Part Content-Type und Relationship besitzt.
     *
     * @param  array{defaults: array<string, string>, overrides: array<string, string>}  $contentTypes  Geparste Content-Types.
     * @param  list<string>  $entries  Dateieinträge des Archivs.
     * @param  ZipArchive  $archive  Geöffnetes Office-Paket.
     * @param  list<string>  $errors  Befundliste, in die neue Befunde geschrieben werden.
     */
    private function validateMacroParts(array $contentTypes, array $entries, ZipArchive $archive, array &$errors): void
    {
        $hasMacroPart = in_array('ppt/vbaProject.bin', $entries, true);
        $hasMacroDefault = ($contentTypes['defaults']['bin'] ?? '') === self::VBA_CONTENT_TYPE;
        $hasMacroRelationship = false;
        foreach ($entries as $entry) {
            if (! str_ends_with($entry, '.rels')) {
                continue;
            }
            $xml = $archive->getFromName($entry);
            if (is_string($xml) && str_contains($xml, '/vbaProject')) {
                $hasMacroRelationship = true;
            }
        }

        if ($hasMacroPart && ! $hasMacroDefault) {
            $errors[] = 'Makro-Part ppt/vbaProject.bin hat keinen VBA-Content-Type';
        }
        if ($hasMacroPart && ! $hasMacroRelationship) {
            $errors[] = 'Makro-Part ppt/vbaProject.bin hat keine VBA-Relationship';
        }
        if (! $hasMacroPart && $hasMacroRelationship) {
            $errors[] = 'VBA-Relationship verweist auf einen fehlenden Makro-Part';
        }
    }
}
