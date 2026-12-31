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

use App\Contracts\Outbox\OutboxHandler;
use App\Jobs\ProcessOutboxMessage;
use App\Models\OutboxMessage;
use App\Outbox\OutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Testet die persistente Outbox für idempotente und wiederholbare Seiteneffekte.
 */
class OutboxFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_enqueue_is_idempotent_for_deduplication_key(): void
    {
        $outbox = app(OutboxService::class);
        $first = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 1], 'unique-key');
        $second = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 2], 'unique-key');

        self::assertSame($first->id, $second->id);
        self::assertSame(1, OutboxMessage::query()->count());
        self::assertSame(['value' => 1], $first->payload);
    }

    public function test_successful_processing_marks_message_as_sent(): void
    {
        SuccessfulOutboxHandler::$received = [];
        $outbox = app(OutboxService::class);
        $message = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 'ok']);

        $outbox->process($message->id);

        $fresh = $message->fresh();
        self::assertNotNull($fresh);
        self::assertSame(OutboxMessage::STATUS_SENT, $fresh->status);
        self::assertNotNull($fresh->sent_at);
        self::assertSame([['value' => 'ok']], SuccessfulOutboxHandler::$received);
    }

    public function test_failing_message_is_retried_and_then_fails(): void
    {
        FailingOutboxHandler::$received = 0;
        $outbox = app(OutboxService::class);
        $message = $outbox->enqueue(FailingOutboxHandler::class, ['value' => 'fail']);
        $message->forceFill(['max_attempts' => 2])->save();

        $outbox->process($message->id);
        $fresh = $message->fresh();
        self::assertNotNull($fresh);
        self::assertSame(OutboxMessage::STATUS_PENDING, $fresh->status);
        self::assertSame(1, $fresh->attempts);
        self::assertNotNull($fresh->last_error);
        self::assertSame('Boom', $fresh->last_error);
        self::assertTrue($fresh->available_at !== null && $fresh->available_at->isFuture());

        $fresh->forceFill(['available_at' => now()->subMinute()])->save();
        $outbox->process($fresh->id);
        $final = $fresh->fresh();
        self::assertNotNull($final);
        self::assertSame(OutboxMessage::STATUS_FAILED, $final->status);
        self::assertSame(2, $final->attempts);
        self::assertSame(2, FailingOutboxHandler::$received);
    }

    public function test_dispatch_due_queues_only_due_pending_messages(): void
    {
        Queue::fake();
        $outbox = app(OutboxService::class);
        $due = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 'due'], 'due');
        $future = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 'future'], 'future');
        $future->forceFill(['available_at' => now()->addHour()])->save();

        self::assertSame(1, $outbox->dispatchDue());
        Queue::assertPushed(ProcessOutboxMessage::class, 1);
        Queue::assertPushed(ProcessOutboxMessage::class, fn (ProcessOutboxMessage $job): bool => $job->messageId === $due->id);
        Queue::assertNotPushed(ProcessOutboxMessage::class, fn (ProcessOutboxMessage $job): bool => $job->messageId === $future->id);
    }

    public function test_queue_outage_does_not_lose_message(): void
    {
        Queue::fake();
        $outbox = app(OutboxService::class);
        $message = $outbox->enqueue(SuccessfulOutboxHandler::class, ['value' => 'durable'], 'durable');

        $pending = $message->fresh();
        self::assertNotNull($pending);
        self::assertSame(OutboxMessage::STATUS_PENDING, $pending->status);
        Queue::assertNothingPushed();

        $outbox->dispatchDue();
        $outbox->process($message->id);
        $sent = $message->fresh();
        self::assertNotNull($sent);
        self::assertSame(OutboxMessage::STATUS_SENT, $sent->status);
    }
}

/**
 * Testhandler, der alle Eingaben erfolgreich aufzeichnet.
 */
class SuccessfulOutboxHandler implements OutboxHandler
{
    /** @var list<array<string, mixed>> */
    public static array $received = [];

    public function handle(array $payload): void
    {
        self::$received[] = $payload;
    }
}

/**
 * Testhandler, der immer fehlschlägt.
 */
class FailingOutboxHandler implements OutboxHandler
{
    public static int $received = 0;

    public function handle(array $payload): void
    {
        self::$received++;

        throw new RuntimeException('Boom');
    }
}
