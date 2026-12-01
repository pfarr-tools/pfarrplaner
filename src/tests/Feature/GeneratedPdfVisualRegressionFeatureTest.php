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
 * Vergleicht normalisierte Renderings eines PDF-Reports mit einer Referenz.
 *
 * Der Vergleich ist bewusst auf stabile Inhalte beschränkt: qpdf --qdf
 * normalisiert die Objektstruktur, flüchtige Metadaten werden entfernt.
 * Die Erstellung der Baseline ist in
 * docs/superpowers/specs/2026-12-01-dokumentenvalidierung.md beschrieben.
 */
class GeneratedPdfVisualRegressionFeatureTest extends TestCase
{
    /** @var string Pfad der Baseline relativ zum Anwendungsstamm. */
    private const BASELINE_PATH = 'tests/Fixtures/visual-regression/bulletin-bl.sha256';

    /** @var string Umgebungsvariable zum bewussten Aktualisieren der Baseline. */
    private const UPDATE_ENV = 'PFARRPLANER_UPDATE_PDF_BASELINE';

    /**
     * Vergleicht den normalisierten Projektionshash mit der eingecheckten Baseline.
     */
    public function test_bulletin_pdf_matches_normalized_reference(): void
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
        $temporaryFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-visual-');
        self::assertIsString($temporaryFile);
        $path = $temporaryFile.'.pdf';
        self::assertTrue(rename($temporaryFile, $path));

        try {
            PDF::html($html)->save($path);
            $hash = $this->normalizedHash($path);
            $baseline = base_path(self::BASELINE_PATH);

            if (getenv(self::UPDATE_ENV) === '1') {
                self::assertTrue(is_dir(dirname($baseline)) || mkdir(dirname($baseline), 0775, true));
                self::assertNotFalse(file_put_contents($baseline, $hash.PHP_EOL));
                self::assertFileExists($baseline);

                return;
            }

            if (! is_file($baseline)) {
                $this->markTestSkipped(
                    'PDF-Visual-Baseline fehlt. Mit '.self::UPDATE_ENV.'=1 im Docker-Container erzeugen und einchecken.'
                );
            }

            $expected = trim((string) file_get_contents($baseline));
            self::assertSame(
                $expected,
                $hash,
                'PDF-Rendering hat sich geändert. Baseline mit '.self::UPDATE_ENV.'=1 neu erzeugen, wenn die Änderung erwartet ist.'
            );
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Normalisiert ein PDF mit qpdf und bildet einen stabilen SHA-256 über den Inhalt.
     *
     * @param  string  $path  Pfad der zu normalisierenden PDF-Datei.
     * @return string Hexadezimaler SHA-256 der normalisierten Darstellung.
     */
    private function normalizedHash(string $path): string
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'pfarrplaner-qdf-');
        self::assertIsString($temporaryFile);
        $normalized = $temporaryFile.'.pdf';
        self::assertTrue(rename($temporaryFile, $normalized));

        try {
            $process = new Process(['qpdf', '--qdf', '--object-streams=disable', $path, $normalized]);
            $process->run();
            self::assertSame(
                0,
                $process->getExitCode(),
                trim($process->getOutput()."\n".$process->getErrorOutput())
            );

            $handle = fopen($normalized, 'rb');
            self::assertIsResource($handle);
            $context = hash_init('sha256');
            try {
                while (($line = fgets($handle)) !== false) {
                    $line = rtrim($line, "\r\n");
                    if (preg_match(
                        '#/(?:CreationDate|ModDate|ID|Producer|Creator)\b|%%(?:CreationDate|ModDate)#',
                        $line
                    ) === 1) {
                        continue;
                    }
                    hash_update($context, $line."\n");
                }
            } finally {
                fclose($handle);
            }

            return hash_final($context);
        } finally {
            if (is_file($normalized)) {
                unlink($normalized);
            }
        }
    }
}
