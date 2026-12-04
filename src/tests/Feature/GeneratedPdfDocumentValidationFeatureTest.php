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

use App\Documents\PDF;
use App\Models\Places\City;
use App\Models\Service;
use App\Reports\BulletinBLReport;
use Carbon\Carbon;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Prüft das HTML-Rendering von PDF-Reports, ohne Chromium zu starten.
 */
class GeneratedPdfDocumentValidationFeatureTest extends TestCase
{
    /**
     * PDF-Reports liefern das HTML mit Titel und Inhalt, das an Browsershot übergeben wird.
     */
    public function test_pdf_report_renders_expected_html(): void
    {
        $report = new BulletinBLReport;
        $html = $report->renderPDF([
            'locations' => [],
            'days' => [],
            'specialServices' => [],
            'start' => '01.12.2026',
            'end' => '31.12.2026',
            'pageno' => 0,
        ]);

        $this->assertStringContainsString('<title>', $html);
        $this->assertStringContainsString('Gottesdienste', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    /**
     * Ein gerendertes PDF enthält den echten Termin, das Datum in Europe/Berlin und die Opferangaben.
     */
    public function test_pdf_report_contains_expected_factual_service_content(): void
    {
        $city = City::factory()->create(['name' => 'Musterstadt']);
        $date = Carbon::create(2026, 12, 6, 18, 0, 0, 'Europe/Berlin');
        self::assertNotNull($date);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => $date->setTimezone('UTC'),
            'offering_amount' => '27.50',
            'offering_goal' => 'Brot für die Welt',
            'offerings_counter1' => 'Anna Beispiel',
            'offerings_counter2' => 'Berta Beispiel',
        ]);

        $html = view('reports.offeringcertificate.render', compact('service'))->render();

        $this->assertStringContainsString('OPFERURKUNDE', $html);
        $this->assertStringContainsString('Datum: 06.12.2026', $html);
        $this->assertStringContainsString('Musterstadt, 06.12.2026', preg_replace('/\s+/', ' ', $html) ?? $html);
        $this->assertStringContainsString('27,50 €', $html);
        $this->assertStringContainsString('Brot für die Welt', $html);
        $this->assertStringContainsString('Anna Beispiel, Berta Beispiel', $html);

        $temporaryFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-factual-report-');
        self::assertIsString($temporaryFile);
        $path = $temporaryFile.'.pdf';
        self::assertTrue(rename($temporaryFile, $path));

        try {
            PDF::html($html)->save($path);
            self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));

            $process = new Process(['qpdf', '--check', $path]);
            $process->run();
            self::assertSame(
                0,
                $process->getExitCode(),
                trim($process->getOutput()."\n".$process->getErrorOutput())
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** A rendered report produces a structurally valid PDF. */
    public function test_pdf_report_output_passes_qpdf_check(): void
    {
        $report = new BulletinBLReport;
        $html = $report->renderPDF([
            'locations' => [],
            'days' => [],
            'specialServices' => [],
            'start' => '01.12.2026',
            'end' => '31.12.2026',
            'pageno' => 0,
        ]);
        $temporaryFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-report-');
        self::assertIsString($temporaryFile);
        $path = $temporaryFile.'.pdf';
        self::assertTrue(rename($temporaryFile, $path));

        try {
            PDF::html($html)->save($path);

            self::assertStringStartsWith('%PDF-', (string) file_get_contents($path));

            $process = new Process(['qpdf', '--check', $path]);
            $process->run();

            self::assertSame(
                0,
                $process->getExitCode(),
                trim($process->getOutput()."\n".$process->getErrorOutput())
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
