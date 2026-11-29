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

use App\Reports\BulletinBLReport;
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
}
