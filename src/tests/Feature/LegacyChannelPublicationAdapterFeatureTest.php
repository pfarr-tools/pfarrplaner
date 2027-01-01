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

use App\Integrations\CommuniApp\CommuniAppIntegration;
use App\Models\Ads\AdConfig;
use App\Models\OutboxMessage;
use App\Models\Places\City;
use App\Models\Publication;
use App\Models\Service;
use App\Outbox\OutboxService;
use App\Publications\Adapters\CommuniAppPublicationAdapter;
use App\Publications\LegacyAdConfigBridge;
use App\Publications\PublicationPayload;
use App\Publications\PublicationService;
use App\Publications\PublicationStatus;
use Carbon\CarbonImmutable;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Prüft konfigurierte Delivery-Adapter für Story und CommuniApp über die Outbox.
 */
class LegacyChannelPublicationAdapterFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Storage::put('liturgy/.json', '{"Tage":[]}');
    }

    public function test_story_adapter_marks_publication_delivered_and_withdrawn(): void
    {
        $service = app(PublicationService::class);
        $publication = $service->publish(new PublicationPayload(
            'service', '1', 'story', 'Titel', 'Text', ['city_id' => 1],
        ));
        $outbox = OutboxMessage::query()->sole();
        app(OutboxService::class)->process($outbox->id);

        $fresh = Publication::query()->findOrFail($publication->id);
        self::assertSame(PublicationStatus::DELIVERED, $fresh->status);
        self::assertSame('story-'.$publication->uuid, $fresh->external_id);
        $service->withdraw($fresh);
        self::assertSame(PublicationStatus::WITHDRAWN, $fresh->fresh()?->status);
    }

    public function test_communiapp_adapter_delivers_and_withdraws_through_outbox(): void
    {
        $city = City::factory()->createOne([
            'communiapp_token' => 'secret-token',
            'communiapp_default_group_id' => 'group-42',
        ]);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'date' => CarbonImmutable::parse('2027-06-06 08:00:00', 'UTC'),
            'title' => 'Jubiläumsgottesdienst',
        ]);
        $config = AdConfig::factory()->createOne([
            'service_id' => $service->id,
            'slug' => 'communiapp',
            'ad_text' => 'Herzlich eingeladen!',
        ]);
        $fake = new class($city) extends CommuniAppIntegration
        {
            /** @var list<array<string, mixed>> */
            private array $published = [];

            /** @var list<string> */
            private array $deleted = [];

            /**
             * Liefert die aufgezeichneten CommuniApp-Nutzdaten.
             *
             * @return list<array<string, mixed>>
             */
            public function publishedEvents(): array
            {
                return $this->published;
            }

            /**
             * Liefert die aufgezeichneten Löschkennungen.
             *
             * @return list<string>
             */
            public function deletedEvents(): array
            {
                return $this->deleted;
            }

            public function __construct(City $city)
            {
                $this->city = $city;
            }

            public function publishEventData(array $data): ResponseInterface
            {
                $this->published[] = $data;

                return new Response(200, [], json_encode(['id' => 'evt-99'], JSON_THROW_ON_ERROR));
            }

            public function deleteEvent(string $externalId): ResponseInterface
            {
                $this->deleted[] = $externalId;

                return new Response(204);
            }
        };
        $adapter = new class($fake) extends CommuniAppPublicationAdapter
        {
            public function __construct(private readonly CommuniAppIntegration $fake) {}

            protected function integrationForCity(City $city): CommuniAppIntegration
            {
                return $this->fake;
            }
        };
        $this->app->instance(CommuniAppPublicationAdapter::class, $adapter);

        $bridge = app(LegacyAdConfigBridge::class);
        $publication = $bridge->publish($config, $service);
        self::assertSame('communiapp', $publication->channel);
        $payload = $publication->payload;
        $metadata = is_array($payload['metadata'] ?? null) ? $payload['metadata'] : [];
        self::assertSame('2027-06-06T08:00:00+00:00', $metadata['starts_at'] ?? null);
        $outbox = OutboxMessage::query()->sole();
        app(OutboxService::class)->process($outbox->id);

        $delivered = Publication::query()->findOrFail($publication->id);
        self::assertSame(PublicationStatus::DELIVERED, $delivered->status);
        self::assertSame('evt-99', $delivered->external_id);
        self::assertCount(1, $fake->publishedEvents());
        self::assertSame('group-42', $fake->publishedEvents()[0]['group']);
        self::assertSame('2027-06-06 10:00:00', $fake->publishedEvents()[0]['dateTime']);
        self::assertSame('Herzlich eingeladen!', $fake->publishedEvents()[0]['description']);

        self::assertSame(1, $bridge->withdraw($config));
        self::assertSame(['evt-99'], $fake->deletedEvents());
        self::assertSame(PublicationStatus::WITHDRAWN, $delivered->fresh()?->status);
    }
}
