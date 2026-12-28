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

use App\HomeScreen\Tabs\StreamingHomeScreenTab;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Verifies the streaming home screen tab data for troubleshooters and active streams.
 */
class StreamingHomeScreenTabFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every visible city receives a signed troubleshooter link, even without active stream key.
     */
    public function test_troubleshooters_include_all_visible_cities(): void
    {
        $streamCity = City::factory()->create([
            'name' => 'Streamstadt',
            'youtube_active_stream_id' => 'active-stream',
        ]);
        $otherVisibleCity = City::factory()->create([
            'name' => 'OhneStream',
            'youtube_active_stream_id' => '',
        ]);
        $hiddenCity = City::factory()->create([
            'name' => 'Verborgen',
            'youtube_active_stream_id' => 'active-stream',
        ]);

        $user = User::factory()->create();
        $user->cities()->attach([$streamCity->id, $otherVisibleCity->id]);
        $this->actingAs($user, 'api');

        $data = (new StreamingHomeScreenTab(['streaming' => ['locations' => []]]))->toArray();
        $this->assertIsArray($data);
        $this->assertArrayHasKey('troubleshooters', $data);
        $this->assertIsArray($data['troubleshooters']);

        $urlsByCity = [];
        foreach ($data['troubleshooters'] as $troubleshooter) {
            $this->assertIsArray($troubleshooter);
            $this->assertIsString($troubleshooter['city'] ?? null);
            $this->assertIsString($troubleshooter['url'] ?? null);
            $urlsByCity[$troubleshooter['city']] = $troubleshooter['url'];
        }

        $this->assertArrayNotHasKey($hiddenCity->name, $urlsByCity);
        $this->assertSame(
            URL::signedRoute('streaming.troubleshooter', ['city' => $streamCity->name]),
            $urlsByCity[$streamCity->name] ?? null
        );
        $this->assertSame(
            URL::signedRoute('streaming.troubleshooter', ['city' => $otherVisibleCity->name]),
            $urlsByCity[$otherVisibleCity->name] ?? null
        );

        $this->assertArrayHasKey('streams', $data);
        $this->assertIsArray($data['streams']);
        $this->assertCount(1, $data['streams']);
    }
}
