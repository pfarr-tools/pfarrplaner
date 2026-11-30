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
use App\Reports\BulletinBLReport;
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
