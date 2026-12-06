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

namespace Tests\Unit\Quality;

use App\FileFormats\PowerPoint;
use App\Support\OpenXmlConformanceValidator;
use DOMDocument;
use PhpOffice\PhpPresentation\IOFactory as PresentationIOFactory;
use PhpOffice\PhpPresentation\PhpPresentation;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Prüft den pragmatischen OpenXML-Konformitätsprüfer an echten Exporten und an Fehlerfällen.
 */
class OpenXmlConformanceValidatorTest extends TestCase
{
    /**
     * Erzeugt einen temporären Pfad mit der gewünschten Dateiendung.
     *
     * @param  string  $extension  Dateiendung ohne Punkt.
     * @return string Pfad einer noch nicht vorhandenen Datei.
     */
    private function temporaryPath(string $extension): string
    {
        $path = tempnam(sys_get_temp_dir(), 'openxml-validation-');
        self::assertIsString($path);
        $target = $path.'.'.$extension;
        self::assertTrue(rename($path, $target));

        return $target;
    }

    /**
     * Erzeugt ein echtes DOCX mit einem fachlichen Termineintrag.
     *
     * @param  string  $path  Zielpfad der DOCX-Datei.
     */
    private function writeDocx(string $path): void
    {
        $phpWord = new PhpWord;
        $phpWord->addSection()->addText('Erntedankgottesdienst am Sonntag, 06.12.2026, 18:00 Uhr, Stadtkirche Musterstadt');
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($path);
    }

    /**
     * Erzeugt ein echtes XLSX-Paket mit einem fachlichen Termineintrag.
     *
     * Das Paket wird unmittelbar als OPC-Zip mit SpreadsheetML-Parts aufgebaut.
     * Damit bleibt der Test unabhängig von der als Ganzes veralteten
     * PhpSpreadsheet-2.x–4.x-Linie, prüft aber weiterhin ein tatsächliches
     * Arbeitsblatt mit einer Zelle inline string.
     *
     * @param  string  $path  Zielpfad der XLSX-Datei.
     */
    private function writeXlsx(string $path): void
    {
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                .'<Default Extension="xml" ContentType="application/xml"/>'
                .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                .'</Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
                .'</Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
                .'<sheets><sheet name="Termine" sheetId="1" r:id="rId1"/></sheets>'
                .'</workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
                .'</Relationships>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
                .'<sheetData><row r="1">'
                .'<c r="A1" t="inlineStr"><is><t>Termin</t></is></c>'
                .'<c r="B1" t="inlineStr"><is><t>Erntedankgottesdienst 06.12.2026 18:00 Musterstadt</t></is></c>'
                .'</row></sheetData>'
                .'</worksheet>',
        ];

        $archive = new ZipArchive;
        self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($parts as $name => $content) {
            self::assertTrue($archive->addFromString($name, $content));
        }
        $archive->close();
    }

    /**
     * Erzeugt ein echtes PPTX und wendet dieselben Paket-Fixes wie die Produktion an.
     *
     * @param  string  $path  Zielpfad der PPTX-Datei.
     */
    private function writePptx(string $path): void
    {
        $presentation = new PhpPresentation;
        $shape = $presentation->getActiveSlide()->createRichTextShape();
        $shape->getActiveParagraph()->createTextRun(
            'Erntedankgottesdienst – 06.12.2026, 18:00 Uhr, Stadtkirche Musterstadt'
        );
        PresentationIOFactory::createWriter($presentation, 'PowerPoint2007')->save($path);

        $patch = PowerPoint::fromFile($path);
        $patch->applyImageFileTypeFix();
        $patch->applySVGFix();
        $patch->applySlideNameFix([]);
        $patch->applyTextEntityDecodingFix();
    }

    /**
     * Liest den Text aller XML-Parts eines Office-Pakets.
     *
     * @param  string  $path  Pfad des Office-Pakets.
     * @return string Verketteter Text aller XML-Parts.
     */
    private function packageText(string $path): string
    {
        $archive = new ZipArchive;
        self::assertTrue($archive->open($path));
        $text = '';
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            if (! is_string($name) || ! str_ends_with($name, '.xml')) {
                continue;
            }
            $xml = $archive->getFromName($name);
            if (! is_string($xml)) {
                continue;
            }
            $document = new DOMDocument;
            if ($document->loadXML($xml, LIBXML_NONET)) {
                $text .= $document->textContent.' ';
            }
        }
        $archive->close();

        return $text;
    }

    /** Ein echtes DOCX besteht die Konformitätsprüfung und enthält den fachlichen Termintext. */
    public function test_generated_docx_passes_conformance_check(): void
    {
        $path = $this->temporaryPath('docx');
        try {
            $this->writeDocx($path);

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_DOCX);

            self::assertSame([], $errors, implode("\n", $errors));
            self::assertStringContainsString('Erntedankgottesdienst', $this->packageText($path));
            self::assertStringContainsString('06.12.2026, 18:00 Uhr', $this->packageText($path));
            self::assertStringContainsString('Musterstadt', $this->packageText($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Ein echtes XLSX besteht die Konformitätsprüfung und enthält die Zelle mit dem Termin. */
    public function test_generated_xlsx_passes_conformance_check(): void
    {
        $path = $this->temporaryPath('xlsx');
        try {
            $this->writeXlsx($path);

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_XLSX);

            self::assertSame([], $errors, implode("\n", $errors));
            self::assertStringContainsString('Erntedankgottesdienst 06.12.2026', $this->packageText($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Ein echtes PPTX besteht die Konformitätsprüfung und enthält den fachlichen Folientext. */
    public function test_generated_pptx_passes_conformance_check(): void
    {
        $path = $this->temporaryPath('pptx');
        try {
            $this->writePptx($path);

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_PPTX);

            self::assertSame([], $errors, implode("\n", $errors));
            self::assertStringContainsString('Erntedankgottesdienst', $this->packageText($path));
            self::assertStringContainsString('06.12.2026, 18:00 Uhr', $this->packageText($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Nicht wohlgeformtes XML wird mit Part und Zeilennummer gemeldet. */
    public function test_malformed_xml_is_reported(): void
    {
        $path = $this->temporaryPath('docx');
        try {
            $this->writeDocx($path);
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path));
            self::assertTrue($archive->addFromString('word/extra.xml', '<root><unclosed></root>'));
            $archive->close();

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_DOCX);

            self::assertNotEmpty($errors);
            self::assertSame([], array_filter($errors, static fn (string $error): bool => ! str_contains($error, 'word/extra.xml')));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Ein Relationships-Ziel ohne Part im Archiv wird gemeldet. */
    public function test_missing_relationship_target_is_reported(): void
    {
        $path = $this->temporaryPath('docx');
        try {
            $this->writeDocx($path);
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path));
            self::assertTrue($archive->addFromString(
                'word/_rels/document.xml.rels',
                '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rIdMissing" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/fehlt.png"/>'
                .'</Relationships>'
            ));
            $archive->close();

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_DOCX);

            self::assertContains('word/_rels/document.xml.rels: Relationships-Ziel existiert nicht: media/fehlt.png', $errors);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Leere Extension-Attribute und fehlende Content-Types werden gemeldet. */
    public function test_empty_extension_and_missing_content_type_are_reported(): void
    {
        $path = $this->temporaryPath('docx');
        try {
            $this->writeDocx($path);
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path));
            self::assertTrue($archive->addFromString(
                '[Content_Types].xml',
                '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                .'<Default Extension="" ContentType="image/jpeg"/>'
                .'</Types>'
            ));
            self::assertTrue($archive->addFromString('word/media/image1.jpg', 'not-an-image'));
            $archive->close();

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_DOCX);

            self::assertContains('[Content_Types].xml enthält ein Default mit leerem Extension-Attribut', $errors);
            self::assertContains('Kein Content-Type für Part: word/document.xml', $errors);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Ein Paket mit nicht führendem Content-Types-Stream wird als Reparaturauslöser gemeldet. */
    public function test_content_types_stream_must_be_first_part(): void
    {
        $path = $this->temporaryPath('pptx');
        try {
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            self::assertTrue($archive->addFromString('docProps/app.xml', '<?xml version="1.0"?><Properties/>'));
            self::assertTrue($archive->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>'));
            $archive->close();

            $errors = (new OpenXmlConformanceValidator)->validate($path, OpenXmlConformanceValidator::TYPE_PPTX);

            self::assertContains('[Content_Types].xml ist nicht der erste Part des Office-Pakets', $errors);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
