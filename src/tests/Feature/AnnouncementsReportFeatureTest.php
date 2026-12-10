<?php

namespace Tests\Feature;

use App\Models\Places\City;
use App\Models\Service;
use App\Reports\AnnouncementsReport;
use App\Services\QRService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Verify Word-specific behavior of the announcements report.
 */
class AnnouncementsReportFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The KonfiApp QR code is requested as PNG for Word compatibility.
     */
    public function test_konfiapp_qr_code_is_requested_as_png(): void
    {
        $city = City::factory()->create();
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'konfiapp_event_qr' => 'event-qr-code',
        ]);
        $service->setRelation('city', $city);
        $cacheKey = 'konfiapp-event-types-'.hash('sha256', '');
        Cache::put($cacheKey, []);
        $imagePath = QRService::generate('test-image', QRService::FORMAT_PNG);

        URL::shouldReceive('route')
            ->once()
            ->with('qrcode', ['value' => 'event-qr-code', 'format' => 'png'], true)
            ->andReturn($imagePath);

        try {
            (new AnnouncementsReport)->renderKonfiAppQR($service);
        } finally {
            @unlink($imagePath);
            Cache::forget($cacheKey);
        }
    }
}
