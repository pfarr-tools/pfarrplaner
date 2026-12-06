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

namespace Tests\Unit\Services;

use App\Services\QRService;
use Tests\TestCase;

class QRServiceUnitTest extends TestCase
{
    public function test_build_command_uses_the_node_qrcode_script(): void
    {
        $command = QRService::buildCommand('/tmp/qr output.svg', '/tmp/payload file.txt');

        $this->assertStringStartsWith('node ', $command);
        $this->assertStringContainsString("'".base_path('scripts/generate-qr.mjs')."'", $command);
        $this->assertStringContainsString("'svg'", $command);
        $this->assertStringContainsString("'/tmp/qr output.svg'", $command);
        $this->assertStringEndsWith("'/tmp/payload file.txt'", $command);
        $this->assertStringNotContainsString('qrencode', $command);
    }

    public function test_build_command_can_request_png_for_word_documents(): void
    {
        $command = QRService::buildCommand('/tmp/qr.png', '/tmp/payload.txt', QRService::FORMAT_PNG);

        $this->assertStringContainsString("'png'", $command);
        $this->assertStringContainsString("'/tmp/qr.png'", $command);
    }

    public function test_generated_svg_matches_the_konfi_app_rendering(): void
    {
        $code = '88c627a6590574182576d6f';
        $file = QRService::generate($code);

        try {
            $svg = (string) file_get_contents($file);
            $expected = (string) file_get_contents(base_path('tests/Fixtures/konfiapp-qr-example.svg'));

            $this->assertStringContainsString('width="380" height="380"', $svg);
            $this->assertStringContainsString('viewBox="0 0 27 27"', $svg);
            $this->assertStringContainsString('shape-rendering="crispEdges"', $svg);
            $this->assertSame($this->extractPaths($expected), $this->extractPaths($svg));
        } finally {
            @unlink($file);
        }
    }

    /**
     * Extrahiert die Pfaddefinitionen aus einem QR-SVG.
     *
     * @param  string  $svg  SVG-Quelltext.
     * @return array<int, string> Pfaddefinitionen in Renderreihenfolge.
     */
    private function extractPaths(string $svg): array
    {
        preg_match_all('/<path[^>]*\sd="([^"]+)"/', $svg, $matches);

        /** @var array<int, string> $paths Pfaddefinitionen. */
        $paths = $matches[1];

        return $paths;
    }
}
