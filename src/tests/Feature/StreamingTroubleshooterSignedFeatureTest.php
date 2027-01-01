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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Covers signed access and mutation protection of the streaming troubleshooter.
 */
class StreamingTroubleshooterSignedFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** The signed troubleshoot page exposes signed action URLs for all buttons. */
    public function test_signed_troubleshooter_page_exposes_signed_action_urls(): void
    {
        $city = City::factory()->create(['name' => 'Streamgemeinde']);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'youtube_url' => '',
        ]);

        $this->get(URL::signedRoute('streaming.troubleshooter', ['city' => $city->name]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('streaming/troubleshooter')
                ->where('city.id', $city->id)
                ->where('actionUrls.activateService.'.$service->id, function (mixed $url) use ($service): bool {
                    return is_string($url)
                        && str_contains($url, '/streaming/activateService/'.$service->id)
                        && str_contains($url, 'signature=');
                })
                ->where('actionUrls.resetService.'.$service->id, function (mixed $url) use ($service): bool {
                    return is_string($url)
                        && str_contains($url, '/streaming/resetService/'.$service->id)
                        && str_contains($url, 'signature=');
                }));
    }

    /** Unsigned access and unknown cities are rejected without granting mutations. */
    public function test_troubleshooter_requires_valid_signature_and_known_city(): void
    {
        $city = City::factory()->create(['name' => 'Streamgemeinde']);
        $service = Service::factory()->create(['city_id' => $city->id]);

        $this->get(route('streaming.troubleshooter', ['city' => $city->name]))
            ->assertUnauthorized();

        $this->get(URL::signedRoute('streaming.troubleshooter', ['city' => 'Unbekannt']))
            ->assertNotFound();

        $this->post(route('streaming.troubleshooter.activateService', ['service' => $service->id]))
            ->assertUnauthorized();
        $this->post(route('streaming.troubleshooter.resetService', ['service' => $service->id]))
            ->assertUnauthorized();
        $this->post(route('streaming.troubleshooter.activateBroadcast', [
            'city' => $city->name,
            'broadcast' => 'broadcast-id',
        ]))->assertUnauthorized();
    }

    /**
     * Prüft echte Inhalte und Sichtbarkeitsgrenzen der signierten Troubleshooter-Seite.
     */
    public function test_signed_troubleshooter_page_lists_only_authorized_services(): void
    {
        $city = City::factory()->createOne(['name' => 'Streamgemeinde']);
        $foreignCity = City::factory()->createOne(['name' => 'Fremdgemeinde']);
        $withStream = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'youtube_url' => 'https://youtu.be/stream-id',
            'hidden' => false,
        ]);
        $withoutStream = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => now()->addDays(3)->setTime(10, 0),
            'youtube_url' => '',
            'hidden' => false,
        ]);
        $hidden = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => now()->addDays(4)->setTime(10, 0),
            'youtube_url' => '',
            'hidden' => true,
        ]);
        $foreign = Service::factory()->createOne([
            'city_id' => $foreignCity->id,
            'date' => now()->addDays(5)->setTime(10, 0),
            'youtube_url' => '',
            'hidden' => false,
        ]);

        $this->get(URL::signedRoute('streaming.troubleshooter', ['city' => $city->name]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('streaming/troubleshooter')
                ->where('nextServicesWithStream.0.id', $withStream->id)
                ->where('nextServicesWithoutStream.0.id', $withoutStream->id)
                ->where('actionUrls.activateService', function (mixed $urls) use ($withStream, $withoutStream, $hidden, $foreign): bool {
                    $urlList = $urls instanceof Collection ? $urls->all() : $urls;
                    if (! is_array($urlList)) {
                        return false;
                    }
                    $keys = array_map(
                        static fn (int|string $key): string => (string) $key,
                        array_keys($urlList),
                    );

                    return in_array((string) $withStream->id, $keys, true)
                        && in_array((string) $withoutStream->id, $keys, true)
                        && ! in_array((string) $hidden->id, $keys, true)
                        && ! in_array((string) $foreign->id, $keys, true);
                }));
    }
}
