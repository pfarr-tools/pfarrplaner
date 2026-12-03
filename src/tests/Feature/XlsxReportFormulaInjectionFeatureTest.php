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

namespace Tests\Feature;

use App\Models\Places\City;
use App\Models\Service;
use App\Reports\SingleMinistryReport;
use DOMDocument;
use DOMElement;
use DOMNodeList;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\TestCase;
use ZipArchive;

/**
 * Checks a real XLSX report export for spreadsheet formula injection.
 */
class XlsxReportFormulaInjectionFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Ensure free-text location values are written as literal cells in the report export.
     *
     * Statt der veralteten Spreadsheet-Klasse werden die Zellen im erzeugten
     * XLSX-Paket selbst geprüft: Die maskierte Textzelle liegt als gemeinsamer
     * String vor, und das Blatt enthält keine Formelzelle.
     */
    public function test_free_text_in_report_export_is_not_a_formula(): void
    {
        $city = City::factory()->create();
        $payload = '=HYPERLINK("https://example.test","click")';
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2026-12-24 10:00:00',
            'special_location' => $payload,
        ]);

        $response = (new SingleMinistryReport)->renderDataToXLSX(
            [
                'ministries' => ['P' => 'Pfarrer:in'],
                'start' => '2026-12-01',
                'end' => '2026-12-31',
                'cities' => [$city->id],
                'includeHeader' => true,
            ],
            Service::query()->whereKey($service->id)->get()
        );

        self::assertInstanceOf(BinaryFileResponse::class, $response);
        $source = $response->getFile()->getPathname();

        try {
            $sheetXml = $this->readPackageEntry($source, 'xl/worksheets/sheet1.xml');
            $sharedStringsXml = $this->readPackageEntry($source, 'xl/sharedStrings.xml');

            $sheet = new DOMDocument;
            self::assertTrue($sheet->loadXML($sheetXml));
            $sheetXpath = new DOMXPath($sheet);
            $sheetXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $formulae = $sheetXpath->query('//x:f');
            self::assertInstanceOf(DOMNodeList::class, $formulae);
            self::assertSame(0, $formulae->length);

            $strings = new DOMDocument;
            self::assertTrue($strings->loadXML($sharedStringsXml));
            $stringsXpath = new DOMXPath($strings);
            $stringsXpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $items = $stringsXpath->query('//x:sst/x:si');
            self::assertInstanceOf(DOMNodeList::class, $items);

            $texts = [];
            foreach ($items as $item) {
                self::assertInstanceOf(DOMElement::class, $item);
                $text = $item->textContent;
                self::assertIsString($text);
                $texts[] = $text;
            }

            self::assertSame(1, count(array_keys($texts, "'".$payload, true)));
            self::assertNotContains($payload, $texts);
        } finally {
            if (is_file($source)) {
                unlink($source);
            }
        }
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
}
