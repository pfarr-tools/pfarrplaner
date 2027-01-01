<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Integrations\KonfiApp\ServiceQrCodeService;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte KonfiApp-QR-Integration des Gottesdienstmodells.
 */
class ServiceQrCodeIntegrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft vorhandene QR-Codes sowie fehlende Ereignistypen und Delegation.
     */
    public function test_existing_qr_code_and_missing_event_type_are_handled(): void
    {
        $service = Service::factory()->create([
            'konfiapp_event_qr' => 'existing-qr',
            'konfiapp_event_type' => 'event',
        ]);
        $integration = app(ServiceQrCodeService::class);

        self::assertSame('existing-qr', $integration->ensureKonfiAppQrCode($service));
        self::assertSame('existing-qr', $service->konfiapp_event_qr);
        self::assertSame('existing-qr', $service->ensureKonfiAppQrCode());

        $empty = Service::factory()->create([
            'konfiapp_event_qr' => null,
            'konfiapp_event_type' => null,
        ]);
        self::assertNull($integration->ensureKonfiAppQrCode($empty));
        self::assertNull($empty->konfiapp_event_qr);
    }
}
