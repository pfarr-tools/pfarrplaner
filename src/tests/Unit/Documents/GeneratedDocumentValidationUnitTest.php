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

namespace Tests\Unit\Documents;

use DOMDocument;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Validiert die Struktur und den Inhalt generierter Dokumente ohne externe Dienste.
 */
class GeneratedDocumentValidationUnitTest extends TestCase
{
    /**
     * Erzeugt den Pfad für eine temporäre Testdatei.
     *
     * @return string Pfad der temporären Datei.
     */
    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'document-validation');

        $this->assertIsString($path);

        return $path;
    }

    /**
     * Erzeugt ein DOCX mit einem Beispielabsatz und gibt seinen Pfad zurück.
     *
     * @return string Pfad der erzeugten DOCX-Datei.
     */
    private function createDocx(): string
    {
        $phpWord = new PhpWord;
        $phpWord->addSection()->addText('Gottesdienst am Sonntag – 29. November 2026');
        $path = $this->temporaryFile();
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($path);

        return $path;
    }

    /**
     * DOCX-Exporte beginnen mit der ZIP-Magic und enthalten die Pflichtbestandteile.
     */
    public function test_generated_docx_has_valid_open_xml_structure(): void
    {
        $path = $this->createDocx();

        $this->assertSame("PK\x03\x04", file_get_contents($path, false, null, 0, 4));

        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($path));
        foreach (['[Content_Types].xml', 'word/document.xml', 'word/styles.xml'] as $required) {
            $this->assertNotFalse($archive->locateName($required), 'Fehlender DOCX-Bestandteil: '.$required);
        }

        $document = new DOMDocument;
        $document->loadXML($archive->getFromName('word/document.xml'));
        $this->assertStringContainsString('Gottesdienst', $document->textContent);
        $this->assertStringContainsString('November 2026', $document->textContent);

        $archive->close();
        unlink($path);
    }

    /**
     * DOCX-Exporte bewahren Umlaute und Sonderzeichen ohne doppelte HTML-Kodierung.
     */
    public function test_generated_docx_preserves_utf8_text(): void
    {
        $path = $this->createDocx();

        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($path));
        $document = new DOMDocument;
        $document->loadXML($archive->getFromName('word/document.xml'));

        $this->assertStringContainsString('–', $document->textContent);
        $this->assertStringNotContainsString('&amp;Auml;', $document->textContent);

        $archive->close();
        unlink($path);
    }

    /**
     * XLSX-Exporte enthalten die Pflichtbestandteile und sind wieder einlesbar.
     */
    public function test_generated_xlsx_roundtrips_cell_values(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'Gemeinde');
        $spreadsheet->getActiveSheet()->setCellValue('B1', 'Musterstadt');
        $path = $this->temporaryFile();

        SpreadsheetIOFactory::createWriter($spreadsheet, 'Xlsx')->save($path);

        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($path));
        $this->assertNotFalse($archive->locateName('xl/workbook.xml'));
        $this->assertNotFalse($archive->locateName('xl/worksheets/sheet1.xml'));
        $archive->close();

        $loaded = SpreadsheetIOFactory::load($path);
        $this->assertSame('Gemeinde', $loaded->getActiveSheet()->getCell('A1')->getValue());
        $this->assertSame('Musterstadt', $loaded->getActiveSheet()->getCell('B1')->getValue());

        unlink($path);
    }
}
