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

use App\Models\OutboxMessage;
use App\Models\People\User;
use App\Models\Publication;
use App\Outbox\OutboxService;
use App\Publications\Contracts\PublicationAdapter;
use App\Publications\PublicationDeliveryHandler;
use App\Publications\PublicationPayload;
use App\Publications\PublicationService;
use App\Publications\PublicationStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Prüft entkoppelte Publikation, Outbox-Zustellung, Fehler und Rücknahme.
 */
class PublicationServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        FakePublicationAdapter::$delivered = 0;
        FakePublicationAdapter::$withdrawn = [];
        config(['publications.adapters.story' => FakePublicationAdapter::class]);
    }

    public function test_publish_is_idempotent_and_delivers_through_outbox(): void
    {
        $user = User::factory()->createOne();
        $service = app(PublicationService::class);
        $payload = new PublicationPayload('service', '42', 'story', 'Titel', 'Text', ['city_id' => 1]);

        $first = $service->publish($payload, $user);
        $second = $service->publish($payload, $user);
        self::assertSame($first->id, $second->id);
        self::assertSame(PublicationStatus::PENDING, $first->status);
        self::assertSame(1, Publication::query()->count());
        $outbox = OutboxMessage::query()->sole();
        self::assertSame(PublicationDeliveryHandler::class, $outbox->handler);

        app(OutboxService::class)->process($outbox->id);
        $delivered = $first->fresh();
        self::assertNotNull($delivered);
        self::assertSame(PublicationStatus::DELIVERED, $delivered->status);
        self::assertSame('ext-'.$first->id, $delivered->external_id);
        self::assertSame(1, FakePublicationAdapter::$delivered);

        $service->deliver($first->id);
        self::assertSame(1, FakePublicationAdapter::$delivered);
    }

    public function test_withdraw_is_idempotent_and_missing_adapter_reports_error(): void
    {
        $service = app(PublicationService::class);
        $publication = $service->publish(new PublicationPayload('service', '1', 'story', 'Titel', 'Text'));
        $service->deliver($publication->id);

        $withdrawn = $service->withdraw($publication);
        self::assertSame(PublicationStatus::WITHDRAWN, $withdrawn->status);
        self::assertNotNull($withdrawn->withdrawn_at);
        $service->withdraw($withdrawn);
        self::assertCount(1, FakePublicationAdapter::$withdrawn);

        config(['publications.adapters.missing' => null]);
        $broken = $service->publish(new PublicationPayload('service', '2', 'missing', 'Titel', 'Text'));
        try {
            $service->deliver($broken->id);
            self::fail('Fehlender Adapter wurde nicht als Fehler gemeldet.');
        } catch (RuntimeException) {
            $fresh = $broken->fresh();
            self::assertNotNull($fresh);
            self::assertSame(PublicationStatus::PENDING, $fresh->status);
            self::assertNotNull($fresh->last_error);
        }
    }
}

/**
 * Testadapter, der Zustellungen und Rücknahmen deterministisch aufzeichnet.
 */
class FakePublicationAdapter implements PublicationAdapter
{
    public static int $delivered = 0;

    /** @var list<string> */
    public static array $withdrawn = [];

    /**
     * Zeichnet eine Zustellung auf und liefert eine externe Kennung.
     */
    public function deliver(Publication $publication): ?string
    {
        self::$delivered++;

        return 'ext-'.$publication->id;
    }

    /**
     * Zeichnet die Rücknahme einer Veröffentlichung auf.
     */
    public function withdraw(Publication $publication): void
    {
        self::$withdrawn[] = $publication->uuid;
    }
}
