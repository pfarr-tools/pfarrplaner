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

namespace App\Audit;

use App\Models\DomainHistoryEntry;
use App\Models\People\User;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;

/**
 * Schreibt und liest fachliche Entscheidungen getrennt von Security-Logs und Change Tracking.
 */
class DomainHistoryService
{
    /**
     * Protokolliert eine fachliche Entscheidung oder einen Statuswechsel.
     *
     * @param  int|string  $subjectId  Kennung des Fachobjekts.
     * @param  array<string, mixed>  $context  Zusätzlicher strukturierter Kontext.
     */
    public function record(
        string $subjectType,
        int|string $subjectId,
        ?User $actor,
        string $decision,
        ?string $previousState = null,
        ?string $newState = null,
        ?string $reason = null,
        array $context = [],
    ): DomainHistoryEntry {
        return DomainHistoryEntry::query()->create([
            'subject_type' => $subjectType,
            'subject_id' => (string) $subjectId,
            'actor_id' => $actor?->id,
            'decision' => $decision,
            'previous_state' => $previousState,
            'new_state' => $newState,
            'reason' => $reason,
            'context' => $context,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Liefert die chronologische Historie eines Fachobjekts.
     *
     * @return Collection<int, DomainHistoryEntry>
     */
    public function forSubject(string $subjectType, int|string $subjectId): Collection
    {
        return DomainHistoryEntry::query()
            ->where('subject_type', $subjectType)
            ->where('subject_id', (string) $subjectId)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Entfernt Historieneinträge, die älter als die Aufbewahrungsfrist sind.
     */
    public function prune(int $retentionDays): int
    {
        if ($retentionDays < 0) {
            throw new RuntimeException('Die Aufbewahrungsfrist darf nicht negativ sein.');
        }

        $deleted = DomainHistoryEntry::query()
            ->where('occurred_at', '<', now()->subDays($retentionDays))
            ->delete();

        return is_numeric($deleted) ? (int) $deleted : 0;
    }
}
