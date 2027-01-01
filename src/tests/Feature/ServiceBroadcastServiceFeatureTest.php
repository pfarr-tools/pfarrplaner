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
use App\Services\ServiceBroadcastService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die ausgelagerten YouTube-/Broadcast-Metadaten des Service-Modells.
 */
class ServiceBroadcastServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_service_delegates_broadcast_metadata_to_service(): void
    {
        Storage::fake();
        Storage::put('liturgy/.json', '{"Tage":[]}');
        Storage::put('liturgy/2027.json', '{"Tage":[]}');
        $city = City::factory()->createOne([
            'youtube_channel_url' => 'https://www.youtube.com/@testgemeinde',
        ]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2027-01-03 16:00:00', 'UTC'),
            'title' => 'Neujahrsgottesdienst',
            'youtube_url' => 'abcdefghijk',
        ]);
        $service->refresh();

        self::assertSame('Neujahrsgottesdienst', $service->broadcastTitle);
        self::assertSame('2027-01-03T16:00:00.000Z', $service->videoTimeString);
        self::assertSame('2027-01-03T16:00:00.000Z', app(ServiceBroadcastService::class)->videoTimeString($service));
        self::assertSame('Neujahrsgottesdienst', $service->getBroadcastSnippet()->getTitle());
        self::assertSame('Neujahrsgottesdienst', $service->getVideoSnippet()->getTitle());
        self::assertIsString($service->broadcastDescription);
        self::assertNotSame('', $service->liveDashboardUrl);
    }
}
