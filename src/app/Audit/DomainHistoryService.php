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
use InvalidArgumentException;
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
        $subjectType = trim($subjectType);
        $decision = trim($decision);
        $subjectId = is_string($subjectId) ? trim($subjectId) : (string) $subjectId;
        if ($subjectType === '' || $decision === '' || $subjectId === '') {
            throw new InvalidArgumentException(
                'Fachliche Historieneinträge benötigen Subjekttyp, Subjektkennung und Entscheidung.'
            );
        }
        $reason = $reason !== null ? trim($reason) : null;

        return DomainHistoryEntry::query()->create([
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'actor_id' => $actor?->id,
            'decision' => $decision,
            'previous_state' => $previousState !== null ? trim($previousState) : null,
            'new_state' => $newState !== null ? trim($newState) : null,
            'reason' => $reason === '' ? null : $reason,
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

    /**
     * Entfernt Historieneinträge nach der konfigurierten Aufbewahrungsfrist.
     */
    public function pruneExpired(): int
    {
        $days = config('audit.domain_history_retention_days', 90);

        return $this->prune(is_numeric($days) ? max(0, (int) $days) : 90);
    }
}
