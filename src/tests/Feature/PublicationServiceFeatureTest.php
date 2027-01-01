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
        FakePublicationAdapter::$failWithdraw = false;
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
            self::assertSame(PublicationStatus::FAILED, $fresh->status);
            self::assertNotNull($fresh->last_error);

            config(['publications.adapters.missing' => FakePublicationAdapter::class]);
            $retried = $service->retry($fresh);
            self::assertSame(PublicationStatus::PENDING, $retried->status);
            self::assertNull($retried->last_error);
            $pending = OutboxMessage::query()
                ->where('status', OutboxMessage::STATUS_PENDING)
                ->orderByDesc('id')
                ->first();
            self::assertNotNull($pending);
            app(OutboxService::class)->process($pending->id);
            self::assertSame(PublicationStatus::DELIVERED, $retried->fresh()?->status);
        }

        $pendingPublication = $service->publish(
            new PublicationPayload('service', '3', 'story', 'Titel', 'Text'),
        );
        $withdrawnPending = $service->withdraw($pendingPublication);
        self::assertSame(PublicationStatus::WITHDRAWN, $withdrawnPending->status);
        self::assertNull($withdrawnPending->external_id);
    }

    public function test_failed_withdraw_keeps_delivered_status_and_records_error(): void
    {
        $service = app(PublicationService::class);
        $publication = $service->publish(
            new PublicationPayload('service', '4', 'story', 'Titel', 'Text'),
        );
        $service->deliver($publication->id);
        FakePublicationAdapter::$failWithdraw = true;
        try {
            $service->withdraw($publication);
            self::fail('Fehlgeschlagene Rücknahme wurde nicht gemeldet.');
        } catch (RuntimeException) {
            $fresh = $publication->fresh();
            self::assertNotNull($fresh);
            self::assertSame(PublicationStatus::DELIVERED, $fresh->status);
            self::assertNotNull($fresh->last_error);
        }
    }

    public function test_release_guard_sanitizes_structured_metadata(): void
    {
        $service = app(PublicationService::class);
        $publication = $service->publish(new PublicationPayload(
            sourceType: 'service',
            sourceId: '5',
            channel: 'story',
            title: 'Titel',
            body: 'Text',
            target: ['city_id' => 7, 'contact_email' => 'intern@example.test'],
            metadata: [
                'service_id' => 5,
                'internal_remarks' => 'Nur intern',
                'participants' => ['Anna'],
                'nested' => ['phone' => '12345', 'safe' => 'ok'],
            ],
        ));
        self::assertSame(['city_id' => 7], $publication->payload['target'] ?? null);
        self::assertSame(
            ['service_id' => 5, 'nested' => ['safe' => 'ok']],
            $publication->payload['metadata'] ?? null,
        );
    }

    public function test_retry_failed_requeues_all_failed_publications(): void
    {
        $service = app(PublicationService::class);
        $failed = $service->publish(new PublicationPayload('service', '6', 'missing', 'Titel', 'Text'));
        try {
            $service->deliver($failed->id);
            self::fail('Fehlender Adapter wurde nicht als Fehler gemeldet.');
        } catch (RuntimeException) {
            self::assertSame(PublicationStatus::FAILED, $failed->fresh()?->status);
        }
        config(['publications.adapters.missing' => FakePublicationAdapter::class]);

        self::assertSame(1, $service->retryFailed());

        $failed->refresh();
        self::assertSame(PublicationStatus::PENDING, $failed->status);
        self::assertNull($failed->last_error);
    }
}

/**
 * Testadapter, der Zustellungen und Rücknahmen deterministisch aufzeichnet.
 */
class FakePublicationAdapter implements PublicationAdapter
{
    public static int $delivered = 0;

    public static bool $failWithdraw = false;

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
        if (self::$failWithdraw) {
            throw new RuntimeException('Rücknahme fehlgeschlagen.');
        }
        self::$withdrawn[] = $publication->uuid;
    }
}
