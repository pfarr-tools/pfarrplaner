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

namespace Tests\Unit;

use App\Support\SpreadsheetFormulaSanitizer;
use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * Verifies escaped cell values in a real XLSX export round trip.
 */
class XlsxFormulaInjectionUnitTest extends TestCase
{
    /**
     * Ensure user text never turns into a formula in a written and reloaded XLSX file.
     *
     * Das Paket wird direkt geschrieben und ausschließlich über IOFactory
     * gelesen und zurückgeschrieben; die veraltete Spreadsheet-Klasse wird
     * dabei weder instanziiert noch mit einem Typhint versehen.
     *
     * @param  string  $value  Free text taken from a report input.
     * @param  int|string  $expected  Cell value expected after reading the export.
     */
    #[DataProvider('freeTextCells')]
    public function test_free_text_is_written_as_literal_cell(string $value, int|string $expected): void
    {
        $escaped = SpreadsheetFormulaSanitizer::escapeFormulaInCell($value);
        self::assertIsString($escaped);

        $path = $this->temporaryFile();
        $this->writeSeedXlsx($path, ['A1' => ['type' => 'string', 'value' => $escaped]]);
        $result = $this->roundTrip($path);

        try {
            $cell = $this->readCell($result, 'A1');
            self::assertNull($cell['formula']);
            self::assertSame('s', $cell['type']);
            self::assertIsString($cell['value']);
            $index = (int) $cell['value'];
            $sharedStrings = $this->readSharedStrings($result);
            self::assertArrayHasKey($index, $sharedStrings);
            self::assertSame($expected, $sharedStrings[$index]);
        } finally {
            unlink($result);
        }
    }

    /**
     * Ensure intentionally generated formulas still work after the export round trip.
     *
     * Eine echte Formel wird als f-Element im Paket geschrieben und muss nach
     * dem Roundtrip weiterhin als Formel mit ihrem berechneten Wert erhalten sein.
     */
    public function test_generated_formulas_are_not_escaped(): void
    {
        $path = $this->temporaryFile();
        $this->writeSeedXlsx($path, [
            'A1' => ['type' => 'number', 'value' => 2],
            'A2' => ['type' => 'number', 'value' => 3],
            'B1' => ['type' => 'formula', 'value' => 'SUM(A1:A2)', 'result' => 5],
        ]);
        $result = $this->roundTrip($path);

        try {
            $cell = $this->readCell($result, 'B1');
            self::assertSame('SUM(A1:A2)', $cell['formula']);
            self::assertSame('5', $cell['value']);
        } finally {
            unlink($result);
        }
    }

    /**
     * Ensure numeric cell values keep their numeric type.
     */
    public function test_numeric_values_keep_their_type(): void
    {
        $escaped = SpreadsheetFormulaSanitizer::escapeFormulaInCell(-12);
        self::assertSame(-12, $escaped);

        $path = $this->temporaryFile();
        $this->writeSeedXlsx($path, ['A1' => ['type' => 'number', 'value' => $escaped]]);
        $result = $this->roundTrip($path);

        try {
            $cell = $this->readCell($result, 'A1');
            self::assertNull($cell['formula']);
            self::assertSame('n', $cell['type']);
            self::assertSame('-12', $cell['value']);
        } finally {
            unlink($result);
        }
    }

    /**
     * Erzeugt einen Pfad für eine temporäre Testdatei.
     *
     * @return string Pfad der temporären Datei.
     */
    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx-formula-test-');
        self::assertIsString($path);

        return $path;
    }

    /**
     * Schreibt eine minimale XLSX-Datei mit den übergebenen Zellen als Eingabe für den Roundtrip.
     *
     * Die Zellen liegen in row-Elementen, weil der PhpSpreadsheet-Reader andere
     * Zellen ignoriert. Das minimale styles.xml verhindert Warnungen beim Laden.
     *
     * @param  string  $path  Zielpfad der Datei.
     * @param  array<string, array{type: 'string', value: string}|array{type: 'number', value: int|float}|array{type: 'formula', value: string, result: int|float}>  $cells  Zellreferenz => Zelle mit Typ und Wert.
     */
    private function writeSeedXlsx(string $path, array $cells): void
    {
        $sharedStrings = [];
        $cellsByRow = [];
        foreach ($cells as $reference => $cell) {
            if ($cell['type'] === 'string') {
                $sharedStrings[] = $cell['value'];
                $cellXml = '<c r="'.$reference.'" t="s"><v>'.(count($sharedStrings) - 1).'</v></c>';
            } elseif ($cell['type'] === 'formula') {
                $cellXml = '<c r="'.$reference.'"><f>'.self::xmlEscape($cell['value']).'</f><v>'.$cell['result'].'</v></c>';
            } else {
                $cellXml = '<c r="'.$reference.'"><v>'.$cell['value'].'</v></c>';
            }
            $row = (int) preg_replace('/\D/', '', $reference);
            $cellsByRow[$row][] = $cellXml;
        }

        $sheetCells = '';
        foreach ($cellsByRow as $row => $rowCells) {
            $sheetCells .= '<row r="'.$row.'">'.implode('', $rowCells).'</row>';
        }

        $sharedStringItems = '';
        foreach ($sharedStrings as $sharedString) {
            $sharedStringItems .= '<si><t>'.self::xmlEscape($sharedString).'</t></si>';
        }

        $archive = new ZipArchive;
        self::assertSame(true, $archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        $archive->addFromString('[Content_Types].xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>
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
            <Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>
            XML);
        $archive->addFromString(
            'xl/worksheets/sheet1.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$sheetCells.'</sheetData></worksheet>'
        );
        $archive->addFromString(
            'xl/sharedStrings.xml',
            '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($sharedStrings)
            .'" uniqueCount="'.count($sharedStrings).'">'.$sharedStringItems.'</sst>'
        );
        $archive->addFromString('xl/styles.xml', <<<'XML'
            <?xml version="1.0" encoding="UTF-8" standalone="yes"?>
            <styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="0"/><fonts count="1"><font/></fonts><fills count="1"><fill/></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs></styleSheet>
            XML);
        $archive->close();
    }

    /**
     * Liest und schreibt die XLSX ausschließlich über IOFactory, ohne die veraltete Spreadsheet-Klasse direkt zu benutzen.
     *
     * @param  string  $path  Pfad der Eingabedatei; wird nach dem Laden entfernt.
     * @return string Pfad der erzeugten Ausgabedatei.
     */
    private function roundTrip(string $path): string
    {
        $target = $this->temporaryFile();
        SpreadsheetIOFactory::createWriter(SpreadsheetIOFactory::load($path), 'Xlsx')->save($target);
        unlink($path);

        return $target;
    }

    /**
     * Liest eine einzelne Zelle aus dem Arbeitsblatt-XML der exportierten Datei.
     *
     * @param  string  $path  Pfad der XLSX-Datei.
     * @param  string  $reference  Gesuchte Zellreferenz, zum Beispiel A1.
     * @return array{type: string, formula: string|null, value: string|null} Zelltyp, Formeltext und Zellwert.
     */
    private function readCell(string $path, string $reference): array
    {
        $sheetXml = $this->readPackageEntry($path, 'xl/worksheets/sheet1.xml');
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($sheetXml));

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $cells = $xpath->query('//x:sheetData/x:row/x:c[@r="'.$reference.'"]');
        self::assertInstanceOf(DOMNodeList::class, $cells);
        self::assertSame(1, $cells->length);
        $cell = $cells->item(0);
        self::assertInstanceOf(DOMElement::class, $cell);

        $type = $cell->getAttribute('t');
        if ($type === '') {
            $type = 'n';
        }

        $formulae = $xpath->query('x:f', $cell);
        self::assertInstanceOf(DOMNodeList::class, $formulae);
        $formula = null;
        if ($formulae->length > 0) {
            $formulaNode = $formulae->item(0);
            self::assertInstanceOf(DOMElement::class, $formulaNode);
            $formulaText = $formulaNode->textContent;
            self::assertIsString($formulaText);
            $formula = $formulaText;
        }

        $values = $xpath->query('x:v', $cell);
        self::assertInstanceOf(DOMNodeList::class, $values);
        $value = null;
        if ($values->length > 0) {
            $valueNode = $values->item(0);
            self::assertInstanceOf(DOMElement::class, $valueNode);
            $valueText = $valueNode->textContent;
            self::assertIsString($valueText);
            $value = $valueText;
        }

        return ['type' => $type, 'formula' => $formula, 'value' => $value];
    }

    /**
     * Liest alle gemeinsamen Textwerte aus dem XLSX-Paket.
     *
     * @param  string  $path  Pfad der XLSX-Datei.
     * @return list<string> Textwerte in der Reihenfolge ihrer Indizes.
     */
    private function readSharedStrings(string $path): array
    {
        $xml = $this->readPackageEntry($path, 'xl/sharedStrings.xml');
        $document = new DOMDocument;
        self::assertTrue($document->loadXML($xml));

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $items = $xpath->query('//x:sst/x:si');
        self::assertInstanceOf(DOMNodeList::class, $items);

        $strings = [];
        foreach ($items as $item) {
            self::assertInstanceOf(DOMElement::class, $item);
            $text = $item->textContent;
            self::assertIsString($text);
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * Liest einen XML-Bestandteil aus einem XLSX-Paket.
     *
     * @param  string  $path  Pfad der XLSX-Datei.
     * @param  string  $name  Name des Paketbestandteils.
     * @return string XML-Inhalt des Bestandteils.
     */
    private function readPackageEntry(string $path, string $name): string
    {
        $archive = new ZipArchive;
        self::assertSame(true, $archive->open($path));
        $content = $archive->getFromName($name);
        $archive->close();
        self::assertIsString($content);

        return $content;
    }

    /**
     * Maskiert XML-Sonderzeichen in einem Zelltext.
     *
     * @param  string  $value  Rohwert der Zelle.
     * @return string XML-kodierter Zelltext.
     */
    private static function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Provide dangerous and harmless free-text cell values.
     *
     * @return array<string, array{string, int|string}>
     */
    public static function freeTextCells(): array
    {
        return [
            'equals' => ['=1+1', "'=1+1"],
            'hyperlink' => ['=HYPERLINK("https://example.test","click")', "'=HYPERLINK(\"https://example.test\",\"click\")"],
            'plus' => ['+1+1', "'+1+1"],
            'minus' => ['-1+1', "'-1+1"],
            'at' => ['@SUM(A1:A2)', "'@SUM(A1:A2)"],
            'ordinary text' => ['Pfarrplaner', 'Pfarrplaner'],
            'marker inside text' => ['Text =1+1', 'Text =1+1'],
        ];
    }
}
