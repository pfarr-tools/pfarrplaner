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

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeDownloadFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_qrcode_route_returns_a_scalable_svg(): void
    {
        $response = $this->get(route('qrcode', '88c627a6590574182576d6f'));

        $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        $svg = (string) $response->getContent();
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('viewBox="0 0 27 27"', $svg);
    }

    public function test_qrcode_route_can_return_png_for_word_documents(): void
    {
        $response = $this->get(route('qrcode', [
            'value' => '88c627a6590574182576d6f',
            'format' => 'png',
        ]));

        $response->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringStartsWith("\x89PNG", (string) $response->getContent());
    }
}
