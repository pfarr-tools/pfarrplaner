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

namespace App\Calendar\Services;

use App\Calendar\Sync\CalendarSyncResult;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\CalendarEntryChange;
use App\Models\Calendar\CalendarSyncToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Verwaltet konsistente kalenderspezifische Sync-Tokens und inkrementelle Änderungen.
 */
class CalendarSyncService
{
    /**
     * Liefert die aktuelle höchste Änderungssequenz.
     */
    public function currentSequence(): int
    {
        /** @var int|string|null $max */
        $max = CalendarEntryChange::query()->max('id');

        return is_numeric($max) ? (int) $max : 0;
    }

    /**
     * Gibt einen neuen Sync-Token für einen Konsistenzstand aus.
     */
    public function issueToken(
        string $subjectType,
        int|string $subjectId,
        string $filterHash,
        string $accessHash,
        ?int $sequence = null,
    ): CalendarSyncToken {
        return CalendarSyncToken::query()->create([
            'token' => Str::random(64),
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'last_sequence' => $sequence ?? $this->currentSequence(),
            'filter_hash' => $filterHash,
            'access_hash' => $accessHash,
            'expires_at' => now()->addDays(30),
        ]);
    }

    /**
     * Liefert Änderungen seit einem Token oder verlangt eine Vollsynchronisation.
     *
     * @param  callable(CalendarEntry): bool  $isVisible  Filter-/Berechtigungsprüfung für aktuelle Einträge.
     */
    public function sync(
        string $tokenValue,
        string $subjectType,
        int|string $subjectId,
        string $filterHash,
        string $accessHash,
        callable $isVisible,
    ): CalendarSyncResult {
        $token = CalendarSyncToken::query()->where('token', $tokenValue)->first();
        $currentSequence = $this->currentSequence();
        $invalid = ! $token instanceof CalendarSyncToken
            || $token->subject_type !== $subjectType
            || $token->subject_id !== (string) $subjectId
            || $token->filter_hash !== $filterHash
            || $token->access_hash !== $accessHash
            || ($token->expires_at !== null && $token->expires_at->isPast());

        if ($invalid) {
            $newToken = $this->issueToken($subjectType, $subjectId, $filterHash, $accessHash, $currentSequence);

            return new CalendarSyncResult([], [], $newToken->token, true, $currentSequence);
        }

        $result = DB::transaction(function () use ($token, $subjectType, $subjectId, $filterHash, $accessHash, $currentSequence, $isVisible): CalendarSyncResult {
            $changes = CalendarEntryChange::query()
                ->where('id', '>', $token->last_sequence)
                ->where('id', '<=', $currentSequence)
                ->orderBy('id')
                ->get();
            $uuids = $changes->pluck('entry_uuid')->all();
            $entries = CalendarEntry::query()
                ->with(['users', 'cities', 'locations', 'tags'])
                ->whereIn('uuid', $uuids)
                ->get()
                ->keyBy('uuid');

            $visibleEntries = [];
            $removed = [];
            $seen = [];
            foreach ($changes as $change) {
                $uuid = $change->entry_uuid;
                if (isset($seen[$uuid]) && $change->change_type !== CalendarEntryChange::TYPE_DELETED) {
                    // Spätere Änderung desselben Eintrags ersetzt frühere.
                }
                $seen[$uuid] = true;
                $entry = $entries->get($uuid);
                if ($change->change_type === CalendarEntryChange::TYPE_DELETED || ! $entry instanceof CalendarEntry || ! $isVisible($entry)) {
                    $removed[$uuid] = $uuid;
                    unset($visibleEntries[$uuid]);

                    continue;
                }
                $visibleEntries[$uuid] = $entry;
                unset($removed[$uuid]);
            }

            $newToken = $this->issueToken($subjectType, $subjectId, $filterHash, $accessHash, $currentSequence);

            return new CalendarSyncResult(
                array_values($visibleEntries),
                array_values($removed),
                $newToken->token,
                false,
                $currentSequence,
            );
        });

        return $result;
    }

    /**
     * Entfernt abgelaufene Tokens und alte Historie; zu alte Tokens lösen Resync aus.
     */
    public function prune(int $changeRetentionDays = 30, int $tokenRetentionDays = 30): int
    {
        $tokens = DB::table('calendar_sync_tokens')
            ->where('expires_at', '<', now())
            ->orWhere('created_at', '<', now()->subDays($tokenRetentionDays))
            ->delete();
        $changes = DB::table('calendar_entry_changes')
            ->where('occurred_at', '<', now()->subDays($changeRetentionDays))
            ->delete();

        return $tokens + $changes;
    }
}
