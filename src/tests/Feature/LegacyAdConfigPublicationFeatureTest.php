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
use App\Models\People\User;
use App\Models\Publication;
use App\Models\Rites\Wedding;
use App\Models\Service;
use App\Outbox\OutboxService;
use App\Publications\Contracts\PublicationAdapter;
use App\Publications\LegacyAdConfigBridge;
use App\Publications\PublicationStatus;
use Illuminate\Auth\Access\AuthorizationException;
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

    public function test_payload_omits_rite_names_and_sensitive_fields_and_requires_release_permission(): void
    {
        $service = Service::factory()->createOne([
            'title' => 'Gottesdienst',
            'internal_remarks' => 'Vertraulich',
        ]);
        Wedding::factory()->createOne([
            'service_id' => $service->id,
            'spouse1_name' => 'Erika Mustermann',
            'spouse2_name' => 'Max Mustermann',
        ]);
        $config = AdConfig::factory()->createOne([
            'service_id' => $service->id,
            'slug' => 'story',
            'offset' => 2,
            'ad_text' => 'Herzlich willkommen!',
        ]);
        $bridge = app(LegacyAdConfigBridge::class);
        $payload = $bridge->payload($config->refresh(), $service->refresh());
        $serialized = json_encode($payload->toArray(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('Mustermann', $serialized);
        self::assertStringNotContainsString('Vertraulich', $serialized);

        $this->expectException(AuthorizationException::class);
        $bridge->publish($config, $service, User::factory()->createOne());
    }

    public function test_changed_config_supersedes_and_withdraws_previous_publication(): void
    {
        $service = Service::factory()->createOne(['title' => 'Gottesdienst']);
        $config = AdConfig::factory()->createOne([
            'service_id' => $service->id,
            'slug' => 'story',
            'offset' => 2,
            'ad_text' => 'Erster Text',
        ]);
        $bridge = app(LegacyAdConfigBridge::class);
        $first = $bridge->publish($config, $service);
        $this->processOutboxMessages();
        $freshFirst = $first->fresh();
        self::assertNotNull($freshFirst);
        self::assertSame(PublicationStatus::DELIVERED, $freshFirst->status);

        $config->update(['ad_text' => 'Zweiter Text']);
        $second = $bridge->publish($config->refresh(), $service->refresh());
        self::assertNotSame($first->id, $second->id);
        $superseded = $first->fresh();
        self::assertNotNull($superseded);
        self::assertSame(PublicationStatus::WITHDRAWN, $superseded->status);
        self::assertSame(PublicationStatus::PENDING, $second->status);
        $this->processOutboxMessages();
        $freshSecond = $second->fresh();
        self::assertNotNull($freshSecond);
        self::assertSame(PublicationStatus::DELIVERED, $freshSecond->status);
        self::assertSame(2, LegacyFakeAdapter::$delivered);
        self::assertSame(1, LegacyFakeAdapter::$withdrawn);
    }

    private function processOutboxMessages(): void
    {
        $outbox = app(OutboxService::class);
        foreach (OutboxMessage::query()->where('status', OutboxMessage::STATUS_PENDING)->get() as $message) {
            if ($message instanceof OutboxMessage) {
                $outbox->process($message->id);
            }
        }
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
