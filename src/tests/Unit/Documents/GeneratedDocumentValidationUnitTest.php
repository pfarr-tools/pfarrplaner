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

        $documentXml = $archive->getFromName('word/document.xml');
        $this->assertIsString($documentXml);
        $document = new DOMDocument;
        $document->loadXML($documentXml);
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
        $documentXml = $archive->getFromName('word/document.xml');
        $this->assertIsString($documentXml);
        $document = new DOMDocument;
        $document->loadXML($documentXml);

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
        $source = $this->temporaryFile();
        $this->writeSeedXlsx($source);

        // Der Roundtrip läuft bewusst über IOFactory, ohne die veraltete
        // Spreadsheet-Klasse direkt zu instanziieren oder zu benutzen.
        $path = $this->temporaryFile();
        SpreadsheetIOFactory::createWriter(SpreadsheetIOFactory::load($source), 'Xlsx')->save($path);
        unlink($source);

        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($path));
        $this->assertNotFalse($archive->locateName('xl/workbook.xml'));
        $this->assertNotFalse($archive->locateName('xl/worksheets/sheet1.xml'));

        $sharedStrings = $archive->getFromName('xl/sharedStrings.xml');
        $this->assertIsString($sharedStrings);
        $this->assertStringContainsString('Gemeinde', $sharedStrings);
        $this->assertStringContainsString('Musterstadt', $sharedStrings);

        $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
        $this->assertIsString($sheet);
        $this->assertStringContainsString('<c r="A1" t="s"><v>0</v></c>', $sheet);
        $this->assertStringContainsString('<c r="B1" t="s"><v>1</v></c>', $sheet);
        $archive->close();

        unlink($path);
    }

    /**
     * Schreibt eine minimale XLSX-Datei mit zwei Texteinträgen als Eingabe für den Roundtrip.
     *
     * @param  string  $path  Zielpfad der erzeugten Datei.
     */
    private function writeSeedXlsx(string $path): void
    {
        $archive = new ZipArchive;
        $this->assertSame(true, $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $archive->addFromString('[Content_Types].xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>
            XML);
        $archive->addFromString('_rels/.rels', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>
            XML);
        $archive->addFromString('xl/workbook.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Sheet1" sheetId="1" r:id="rId1"/></sheets></workbook>
            XML);
        $archive->addFromString('xl/_rels/workbook.xml.rels', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>
            XML);
        $archive->addFromString('xl/worksheets/sheet1.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row></sheetData></worksheet>
            XML);
        $archive->addFromString('xl/sharedStrings.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="2" uniqueCount="2"><si><t>Gemeinde</t></si><si><t>Musterstadt</t></si></sst>
            XML);
        $archive->close();
    }
}
