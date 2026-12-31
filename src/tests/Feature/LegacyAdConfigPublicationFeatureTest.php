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
use App\Models\OutboxMessage;
use App\Models\Publication;
use App\Models\Service;
use App\Outbox\OutboxService;
use App\Publications\Contracts\PublicationAdapter;
use App\Publications\LegacyAdConfigBridge;
use App\Publications\PublicationStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die kompatible Überführung von AdConfig in die Publikationsschicht.
 */
class LegacyAdConfigPublicationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        LegacyFakeAdapter::$delivered = 0;
        LegacyFakeAdapter::$withdrawn = 0;
        config(['publications.adapters.story' => LegacyFakeAdapter::class]);
    }

    public function test_ad_config_payload_is_data_minimal_and_publish_is_idempotent(): void
    {
        $service = Service::factory()->createOne([
            'title' => 'Gottesdienst',
            'internal_remarks' => 'Nur intern',
            'description' => 'Beschreibung',
        ]);
        $config = AdConfig::factory()->createOne([
            'service_id' => $service->id,
            'slug' => 'story',
            'offset' => 2,
            'ad_text' => 'Komm vorbei!',
        ]);
        $bridge = app(LegacyAdConfigBridge::class);

        $first = $bridge->publish($config, $service);
        $second = $bridge->publish($config, $service);
        self::assertSame($first->id, $second->id);
        self::assertSame('ad_config', $first->source_type);
        self::assertSame((string) $config->id, $first->source_id);
        self::assertSame('story', $first->channel);
        self::assertSame('Komm vorbei!', $first->payload['body'] ?? null);
        self::assertStringNotContainsString('Nur intern', json_encode($first->payload, JSON_THROW_ON_ERROR));

        $outbox = OutboxMessage::query()->sole();
        app(OutboxService::class)->process($outbox->id);
        $delivered = Publication::query()->findOrFail($first->id);
        self::assertSame(PublicationStatus::DELIVERED, $delivered->status);
        self::assertSame(1, LegacyFakeAdapter::$delivered);

        self::assertSame(1, $bridge->withdraw($config));
        self::assertSame(PublicationStatus::WITHDRAWN, $delivered->fresh()?->status);
        self::assertSame(1, LegacyFakeAdapter::$withdrawn);
    }
}

/**
 * Zeichnet Zustellungen und Rücknahmen für den Brückentest auf.
 */
class LegacyFakeAdapter implements PublicationAdapter
{
    public static int $delivered = 0;

    public static int $withdrawn = 0;

    public function deliver(Publication $publication): ?string
    {
        self::$delivered++;

        return 'legacy-'.$publication->id;
    }

    public function withdraw(Publication $publication): void
    {
        self::$withdrawn++;
    }
}
