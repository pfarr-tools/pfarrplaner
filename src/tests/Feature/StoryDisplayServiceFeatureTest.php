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

use App\Models\Ads\AdConfig;
use App\Models\Publication;
use App\Models\Service;
use App\Publications\PublicationStatus;
use App\Publications\StoryDisplayService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die Story-Werbeauswahl über RecurrenceService und Publikationsstatus.
 */
class StoryDisplayServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_story_respects_offset_and_withdrawal(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 12:00:00', 'Europe/Berlin');
        $active = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-12 10:00:00', 'Europe/Berlin'),
            'title' => 'Aktiver Gottesdienst',
        ]);
        $activeConfig = AdConfig::factory()->createOne([
            'service_id' => $active->id,
            'slug' => 'story',
            'offset' => 3,
            'ad_text' => 'Komm vorbei!',
        ]);
        $future = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-20 10:00:00', 'Europe/Berlin'),
            'title' => 'Zukünftiger Gottesdienst',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $future->id,
            'slug' => 'story',
            'offset' => 2,
            'ad_text' => 'Später',
        ]);

        $service = app(StoryDisplayService::class);
        $stories = $service->activeStories($now);
        self::assertCount(1, $stories);
        $occurence = $stories->first();
        self::assertNotNull($occurence);
        self::assertSame($active->id, $occurence->service_id);
        self::assertSame('Komm vorbei!', $occurence->getAdText('story'));
        self::assertNotNull($occurence->getAttribute('adStart'));

        Publication::query()->create([
            'source_type' => 'ad_config',
            'source_id' => (string) $activeConfig->id,
            'channel' => 'story',
            'status' => PublicationStatus::WITHDRAWN,
            'payload' => ['title' => 'zurückgenommen'],
            'withdrawn_at' => $now,
        ]);
        self::assertCount(0, $service->activeStories($now));

        $response = $this->get(route('adcentral.stories'));
        $response->assertOk();
        self::assertStringContainsString('Stories', (string) $response->getContent());
    }

    public function test_active_story_uses_publication_snapshot_and_hides_failed_publication(): void
    {
        $now = CarbonImmutable::parse('2026-06-10 12:00:00', 'Europe/Berlin');
        $service = Service::factory()->createOne([
            'date' => CarbonImmutable::parse('2026-06-12 10:00:00', 'Europe/Berlin'),
            'title' => 'Serientitel',
        ]);
        $config = AdConfig::factory()->createOne([
            'service_id' => $service->id,
            'slug' => 'story',
            'offset' => 3,
            'ad_text' => 'Konfigurationstext',
        ]);
        $delivered = Publication::query()->create([
            'source_type' => 'ad_config',
            'source_id' => (string) $config->id,
            'channel' => 'story',
            'status' => PublicationStatus::DELIVERED,
            'payload' => [
                'title' => 'Snapshot-Titel',
                'body' => 'Snapshot-Text',
                'metadata' => ['offset' => 3],
            ],
            'published_at' => $now,
        ]);
        $display = app(StoryDisplayService::class);
        $stories = $display->activeStories($now);
        self::assertCount(1, $stories);
        $occurrence = $stories->first();
        self::assertNotNull($occurrence);
        self::assertSame('Snapshot-Text', $occurrence->getAdText('story'));
        self::assertSame('Snapshot-Titel', $occurrence->getAdTitle('story'));
        self::assertNotNull($occurrence->getAttribute('adStart'));

        Publication::query()->create([
            'source_type' => 'ad_config',
            'source_id' => (string) $config->id,
            'channel' => 'story',
            'status' => PublicationStatus::FAILED,
            'payload' => ['title' => 'Fehlgeschlagen', 'body' => 'Nicht anzeigen'],
        ]);
        self::assertSame(0, $display->activeStories($now)->count());
        self::assertNotNull($delivered->fresh());
    }
}
