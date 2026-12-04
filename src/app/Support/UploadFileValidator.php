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

use finfo;
use RuntimeException;
use ZipArchive;

/**
 * Prüft Dateiname, MIME-Angabe und tatsächlichen Inhalt von Anhang-Uploads.
 *
 * Die Endung wird gegen eine Positivliste geprüft; gefährliche Doppelendungen
 * wie `gottesdienst.php.jpg` werden unabhängig von der letzten Endung
 * abgelehnt. Beim Abschluss einer Upload-Sitzung wird zusätzlich der
 * tatsächliche Inhalt gegen die Endung geprüft, damit getarnte aktive Dateien
 * nicht als harmlose Anhänge gespeichert werden.
 */
class UploadFileValidator
{
    /** @var array<string, list<string>> MIME-Typen, die zum Inhalt einer Endung passen. */
    private const CONTENT_MIME = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'gif' => ['image/gif'],
        'webp' => ['image/webp'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp', 'image/vnd.wap.wbmp'],
        'pdf' => ['application/pdf'],
        'doc' => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
        'xls' => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage'],
        'ppt' => ['application/vnd.ms-powerpoint', 'application/CDFV2', 'application/x-ole-storage'],
    ];

    /** @var array<string, string> Pflichtbestandteil im ZIP-Paket je Endung. */
    private const ZIP_MARKERS = [
        'docx' => 'word/document.xml',
        'xlsx' => 'xl/workbook.xml',
        'pptx' => 'ppt/presentation.xml',
        'idml' => 'designmap.xml',
    ];

    /** @var array<string, string> Erwarteter MIME-Typ im ODF-Paket je Endung. */
    private const ODF_MIMES = [
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'odp' => 'application/vnd.oasis.opendocument.presentation',
    ];

    /** @var array<string, list<string>> Erlaubte Endungen und MIME-Typen. */
    private array $allowedTypes;

    /** @var int Maximale entpackte Größe eines Archivs in Bytes. */
    private int $maxUncompressed;

    /** @var int Maximale Anzahl von Archivdateien. */
    private int $maxFiles;

    /** @var int Maximales Kompressionsverhältnis; 0 deaktiviert die Prüfung. */
    private int $maxRatio;

    /** @var finfo Inhaltserkennung anhand der Magic Bytes. */
    private finfo $detector;

    /**
     * Initialisiert den Prüfer mit den konfigurierten Grenzen und Formaten.
     *
     * @param  array<string, list<string>>|null  $allowedTypes  Erlaubte Endungen; ohne Angabe aus der Konfiguration.
     * @param  int  $maxUncompressed  Maximale entpackte Größe eines Archivs in Bytes.
     * @param  int  $maxFiles  Maximale Anzahl von Archivdateien.
     * @param  int  $maxRatio  Maximales Kompressionsverhältnis; 0 deaktiviert die Prüfung.
     */
    public function __construct(
        ?array $allowedTypes = null,
        int $maxUncompressed = UploadArchiveLimits::DEFAULT_MAX_UNCOMPRESSED,
        int $maxFiles = UploadArchiveLimits::DEFAULT_MAX_FILES,
        int $maxRatio = UploadArchiveLimits::DEFAULT_MAX_RATIO
    ) {
        if ($allowedTypes !== null) {
            $this->allowedTypes = $allowedTypes;
        } else {
            /** @var array<string, list<string>>|null $configured */
            $configured = config('attachments.validation.allowed_types');
            $this->allowedTypes = $configured ?? [];
        }
        $this->maxUncompressed = $maxUncompressed;
        $this->maxFiles = $maxFiles;
        $this->maxRatio = $maxRatio;
        $this->detector = new finfo(FILEINFO_MIME_TYPE);
    }

    /**
     * Prüft Dateiname und optional den vom Browser gemeldeten MIME-Typ.
     *
     * Bei mehreren Endungsteilen wird eine gefährliche Endung unabhängig von ihrer
     * Position als Doppelendung gemeldet, auch wenn die letzte Endung selbst nicht
     * erlaubt ist. Ein einzelner gefährlicher Endungsteil bleibt eine normale
     * Endungsablehnung.
     *
     * @param  string  $filename  Dateiname aus dem Upload-Request.
     * @param  string|null  $mimeType  Vom Browser gemeldeter MIME-Typ oder null.
     * @return string|null Fehlermeldung oder null bei einem zulässigen Namen.
     */
    public function filenameError(string $filename, ?string $mimeType): ?string
    {
        $extension = $this->extension($filename);
        if ($extension === null) {
            return 'Der Dateiname enthält keine gültige Endung.';
        }
        $parts = preg_split('/[.\s]+/', strtolower($filename)) ?: [];
        if (count($parts) > 2) {
            foreach ($parts as $part) {
                if (in_array($part, UploadArchiveLimits::DANGEROUS_EXTENSIONS, true)) {
                    return 'Der Dateiname enthält eine gefährliche Doppelendung.';
                }
            }
        }
        if (! isset($this->allowedTypes[$extension])) {
            return 'Die Dateiendung '.$extension.' ist nicht erlaubt.';
        }
        if ($mimeType !== null && $mimeType !== '' && ! $this->declaredMimeAllowed($extension, $mimeType)) {
            return 'Der angegebene MIME-Typ passt nicht zur Dateiendung.';
        }

        return null;
    }

    /**
     * Prüft den vollständigen Inhalt eines Uploads gegen die Dateiendung.
     *
     * @param  string  $filename  Bereits geprüfter Dateiname.
     * @param  string  $content  Vollständiger Inhalt aller Upload-Chunks.
     * @return string|null Fehlermeldung oder null bei passendem Inhalt.
     */
    public function contentError(string $filename, string $content): ?string
    {
        $extension = $this->extension($filename);
        if ($extension === null || ! isset($this->allowedTypes[$extension])) {
            return 'Die Dateiendung des Uploads ist nicht erlaubt.';
        }
        $detected = $this->detector->buffer($content);
        if (! is_string($detected)) {
            return 'Der Dateiinhalt konnte nicht geprüft werden.';
        }
        if (isset(self::ZIP_MARKERS[$extension]) || isset(self::ODF_MIMES[$extension])
            || in_array($extension, ['zip', 'idml'], true)) {
            return $this->zipContentError($extension, $content);
        }
        if ($extension === 'txt' || $extension === 'csv') {
            return $this->textContentError($content, $detected, $extension);
        }
        $expected = self::CONTENT_MIME[$extension] ?? null;
        if ($expected !== null && ! in_array($detected, $expected, true)) {
            return 'Der Dateiinhalt passt nicht zur Endung '.$extension.'.';
        }

        return null;
    }

    /**
     * Ermittelt die Endung eines Dateinamens und weist Pfadanteile zurück.
     *
     * @param  string  $filename  Zu prüfender Dateiname.
     * @return string|null Klein geschriebene Endung ohne Punkt oder null.
     */
    private function extension(string $filename): ?string
    {
        if ($filename === '' || preg_match('/[\x00-\x1f\x7f\\\\\/]/', $filename) === 1) {
            return null;
        }
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        return $extension === '' ? null : $extension;
    }

    /**
     * Vergleicht den gemeldeten MIME-Typ mit der Positivliste der Endung.
     *
     * @param  string  $extension  Endung ohne Punkt.
     * @param  string  $mimeType  Gemeldeter MIME-Typ.
     * @return bool Wahr, wenn der MIME-Typ für die Endung erlaubt ist.
     */
    private function declaredMimeAllowed(string $extension, string $mimeType): bool
    {
        $allowed = array_map('strtolower', $this->allowedTypes[$extension] ?? []);

        return in_array(strtolower($mimeType), $allowed, true);
    }

    /**
     * Prüft Textdateien auf Zeichensatz, Steuerzeichen und aktive Inhalte.
     *
     * @param  string  $content  Vollständiger Dateiinhalt.
     * @param  string  $detected  Erkannter MIME-Typ.
     * @param  string  $extension  Endung ohne Punkt.
     * @return string|null Fehlermeldung oder null bei unbedenklichem Text.
     */
    private function textContentError(string $content, string $detected, string $extension): ?string
    {
        if (! str_starts_with($detected, 'text/') && ! in_array($detected, ['application/csv'], true)) {
            return 'Der Dateiinhalt passt nicht zur Endung '.$extension.'.';
        }
        if (str_contains($content, "\0") || preg_match('/<\?php|<script\b|<!doctype\s+html/i', $content) === 1) {
            return 'Die Textdatei enthält aktive oder binäre Inhalte.';
        }

        return null;
    }

    /**
     * Prüft ZIP-basierte Formate auf Grenzen, Lesbarkeit und Pflichtbestandteile.
     *
     * @param  string  $extension  Endung ohne Punkt.
     * @param  string  $content  Vollständiger Dateiinhalt.
     * @return string|null Fehlermeldung oder null bei einem gültigen Paket.
     */
    private function zipContentError(string $extension, string $content): ?string
    {
        $path = tempnam(sys_get_temp_dir(), 'pfarrplaner-upload-');
        if (! is_string($path)) {
            return 'Die temporäre Datei für die Archivprüfung konnte nicht angelegt werden.';
        }

        try {
            if (file_put_contents($path, $content) === false) {
                return 'Der Upload konnte nicht für die Archivprüfung zwischengespeichert werden.';
            }
            try {
                UploadArchiveLimits::assertFileWithinLimits($path, $this->maxUncompressed, $this->maxFiles, $this->maxRatio);
            } catch (RuntimeException $exception) {
                return $exception->getMessage();
            }
            $archive = new ZipArchive;
            if ($archive->open($path) !== true) {
                return 'Der Dateiinhalt ist kein lesbares ZIP-Archiv.';
            }
            try {
                return $this->zipStructureError($archive, $extension);
            } finally {
                $archive->close();
            }
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Prüft die für ein Format erforderlichen Bestandteile eines ZIP-Pakets.
     *
     * @param  ZipArchive  $archive  Geöffnetes Archiv.
     * @param  string  $extension  Endung ohne Punkt.
     * @return string|null Fehlermeldung oder null bei einem passenden Paket.
     */
    private function zipStructureError(ZipArchive $archive, string $extension): ?string
    {
        $marker = self::ZIP_MARKERS[$extension] ?? null;
        if ($marker !== null && $archive->locateName($marker) === false) {
            return 'Das Paket enthält den Pflichtbestandteil '.$marker.' nicht.';
        }
        $odfMime = self::ODF_MIMES[$extension] ?? null;
        if ($odfMime !== null) {
            $declared = $archive->getFromName('mimetype');
            if (! is_string($declared) || trim($declared) !== $odfMime) {
                return 'Das ODF-Paket hat keinen passenden MIME-Typ.';
            }
        }

        return null;
    }
}
