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

namespace App\Outbox;

use App\Contracts\Outbox\OutboxHandler;
use App\Jobs\ProcessOutboxMessage;
use App\Models\OutboxMessage;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Steuert idempotente, wiederholbare Seiteneffekte über eine persistente Outbox.
 */
class OutboxService
{
    /**
     * Legt eine Outbox-Nachricht idempotent an.
     *
     * @param  class-string<OutboxHandler>  $handler  Handler-Klasse.
     * @param  array<string, mixed>  $payload  Serialisierbare Nutzdaten.
     * @param  string|null  $deduplicationKey  Eindeutiger fachlicher Schlüssel.
     */
    public function enqueue(string $handler, array $payload, ?string $deduplicationKey = null): OutboxMessage
    {
        if ($deduplicationKey !== null) {
            $existing = OutboxMessage::query()->where('deduplication_key', $deduplicationKey)->first();
            if ($existing instanceof OutboxMessage) {
                return $existing;
            }
        }

        return OutboxMessage::query()->create([
            'deduplication_key' => $deduplicationKey,
            'handler' => $handler,
            'payload' => $payload,
            'status' => OutboxMessage::STATUS_PENDING,
            'attempts' => 0,
            'max_attempts' => 5,
            'available_at' => now(),
        ]);
    }

    /**
     * Stellt fällige Nachrichten über die Queue zu.
     *
     * @return int Anzahl zugestellter Queue-Aufträge.
     */
    public function dispatchDue(int $limit = 100): int
    {
        $messages = OutboxMessage::query()
            ->where('status', OutboxMessage::STATUS_PENDING)
            ->where(static function (Builder $query): void {
                $query->whereNull('available_at')->orWhere('available_at', '<=', now());
            })
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($messages as $message) {
            ProcessOutboxMessage::dispatch($message->id);
        }

        return $messages->count();
    }

    /**
     * Verarbeitet eine Outbox-Nachricht mit Sperre und Fehlerbehandlung.
     *
     * @throws RuntimeException Wenn die Nachricht nicht verarbeitet werden kann.
     */
    public function process(int $messageId): void
    {
        /** @var OutboxMessage|null $message */
        $message = DB::transaction(static function () use ($messageId): ?OutboxMessage {
            /** @var OutboxMessage|null $locked */
            $locked = OutboxMessage::query()->whereKey($messageId)->lockForUpdate()->first();
            if ($locked === null || $locked->status === OutboxMessage::STATUS_SENT) {
                return null;
            }
            $locked->status = OutboxMessage::STATUS_PROCESSING;
            $locked->locked_at = now();
            $locked->save();

            return $locked;
        });

        if ($message === null) {
            return;
        }

        try {
            $handlerClass = $message->handler;
            if (! class_exists($handlerClass) || ! is_subclass_of($handlerClass, OutboxHandler::class)) {
                throw new RuntimeException('Outbox-Handler ist ungültig: '.$handlerClass);
            }
            /** @var OutboxHandler $handler */
            $handler = app($handlerClass);
            $handler->handle($message->payload);

            $message->forceFill([
                'status' => OutboxMessage::STATUS_SENT,
                'sent_at' => now(),
                'locked_at' => null,
                'last_error' => null,
            ])->save();
        } catch (Throwable $exception) {
            $message->attempts++;
            $message->last_error = mb_substr($exception->getMessage(), 0, 2000);
            $message->locked_at = null;
            if ($message->attempts >= $message->max_attempts) {
                $message->status = OutboxMessage::STATUS_FAILED;
                $message->available_at = null;
                Log::error('Outbox-Nachricht endgültig fehlgeschlagen.', [
                    'outbox_message_id' => $message->id,
                    'handler' => $message->handler,
                    'attempts' => $message->attempts,
                    'exception' => $exception::class,
                ]);
                report($exception);
            } else {
                $message->status = OutboxMessage::STATUS_PENDING;
                $message->available_at = $this->nextAvailableAt($message->attempts);
            }
            $message->save();
        }
    }

    /**
     * Entfernt erfolgreich zugestellte Nachrichten nach Ablauf der Aufbewahrung.
     */
    public function prune(int $days = 30): int
    {
        return DB::table('outbox_messages')
            ->where('status', OutboxMessage::STATUS_SENT)
            ->where('sent_at', '<', now()->subDays($days))
            ->delete();
    }

    /**
     * Berechnet den exponentiellen Wiederholungszeitpunkt.
     */
    private function nextAvailableAt(int $attempt): Carbon
    {
        $delaySeconds = min(3600, 5 * (2 ** max(0, $attempt - 1)));

        return now()->addSeconds($delaySeconds);
    }
}
