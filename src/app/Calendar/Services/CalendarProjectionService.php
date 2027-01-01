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

use App\Calendar\Contracts\CalendarProjector;
use App\Calendar\Data\CalendarEntryData;
use App\Calendar\Data\ProjectionResult;
use App\Calendar\Support\CalendarSourceMap;
use App\Models\Calendar\CalendarEntry;
use App\Models\Calendar\CalendarEntryChange;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Synchronisiert fachliche Projectors idempotent mit dem Calendar Read Model.
 *
 * Pro Quelldatensatz werden fehlende Einträge angelegt, inhaltlich geänderte
 * Einträge mit erhöhter Revision aktualisiert und nicht mehr gelieferte
 * Einträge entfernt. Unveränderte Einträge behalten Revision, Hash und UUID.
 */
class CalendarProjectionService
{
    /**
     * Stellt sicher, dass die benötigten Quelltypen mindestens einmal projiziert sind.
     *
     * @param  list<string>|null  $sourceTypes  Zu prüfende Quellaliasse; ohne Angabe alle Standardquellen.
     */
    public function ensureProjected(?array $sourceTypes = null): void
    {
        $types = $sourceTypes ?? ['service', 'absence', 'baptism', 'funeral', 'wedding'];
        foreach ($types as $sourceType) {
            if (! CalendarEntry::query()->where('source_type', $sourceType)->exists()) {
                $this->projectAll($sourceType);
            }
        }
    }

    /**
     * Projiziert alle registrierten Quellen oder nur einen Quelltyp.
     *
     * @param  string|null  $sourceType  Optionaler Quellalias.
     */
    public function projectAll(?string $sourceType = null): ProjectionResult
    {
        return $this->runProjection($sourceType, null, false);
    }

    /**
     * Projiziert einen einzelnen fachlichen Datensatz neu.
     */
    public function projectSource(string $sourceType, string $sourceId): ProjectionResult
    {
        if (! CalendarSourceMap::has($sourceType)) {
            throw new InvalidArgumentException('Unbekannter Kalenderquellen-Alias: '.$sourceType);
        }

        return $this->runProjection($sourceType, $sourceId, false);
    }

    /**
     * Prüft das Read Model gegen die Projectors, ohne es zu verändern.
     */
    public function verify(?string $sourceType = null, ?string $sourceId = null): ProjectionResult
    {
        if ($sourceType !== null && ! CalendarSourceMap::has($sourceType)) {
            throw new InvalidArgumentException('Unbekannter Kalenderquellen-Alias: '.$sourceType);
        }

        return $this->runProjection($sourceType, $sourceId, true);
    }

    /**
     * Repariert Abweichungen zwischen Projectors und Read Model.
     */
    public function repair(?string $sourceType = null, ?string $sourceId = null): ProjectionResult
    {
        if ($sourceType !== null && ! CalendarSourceMap::has($sourceType)) {
            throw new InvalidArgumentException('Unbekannter Kalenderquellen-Alias: '.$sourceType);
        }

        return $this->runProjection($sourceType, $sourceId, false);
    }

    /**
     * Führt Projektion oder Prüfung für ausgewählte Projectors aus.
     */
    private function runProjection(?string $sourceType, ?string $sourceId, bool $dryRun): ProjectionResult
    {
        $result = new ProjectionResult;
        foreach ($this->projectors($sourceType) as $projector) {
            $type = $projector->sourceType();
            if (! CalendarSourceMap::has($type)) {
                throw new RuntimeException('Projector verwendet unbekannten Quellalias: '.$type);
            }

            if ($sourceId !== null) {
                $entries = $this->collect($projector->projectSource($sourceId), $type, $sourceId);
                $result = $result->merge($this->syncSource($type, $sourceId, $entries, $dryRun));

                continue;
            }

            $bySource = [];
            foreach ($projector->projectAll() as $entry) {
                $this->assertEntryMatchesType($entry, $type);
                $bySource[$entry->sourceId][$this->entryKey($entry->sourceKey)] = $entry;
            }
            foreach ($bySource as $entrySourceId => $entries) {
                $result = $result->merge($this->syncSource($type, (string) $entrySourceId, array_values($entries), $dryRun));
            }
            if (! $dryRun) {
                $result = $result->merge($this->deleteStaleEntries($type, $bySource));
            } else {
                $result = $result->merge($this->countStaleEntries($type, $bySource));
            }
        }

        return $result;
    }

    /**
     * @return list<CalendarProjector>
     */
    private function projectors(?string $sourceType): array
    {
        /** @var list<class-string> $classes */
        $classes = config('calendar.projectors', []);
        if (! is_array($classes)) {
            return [];
        }
        $projectors = [];
        foreach ($classes as $class) {
            if (! is_string($class) || ! class_exists($class)) {
                throw new RuntimeException('Ungültige Projector-Klasse: '.$class);
            }
            $projector = app($class);
            if (! $projector instanceof CalendarProjector) {
                throw new RuntimeException('Klasse ist kein CalendarProjector: '.$class);
            }
            if ($sourceType === null || $projector->sourceType() === $sourceType) {
                $projectors[] = $projector;
            }
        }

        return $projectors;
    }

    /**
     * @param  iterable<int, CalendarEntryData>  $entries
     * @return list<CalendarEntryData>
     */
    private function collect(iterable $entries, string $sourceType, string $sourceId): array
    {
        $result = [];
        foreach ($entries as $entry) {
            $this->assertEntryMatchesType($entry, $sourceType);
            if ($entry->sourceId !== $sourceId) {
                throw new RuntimeException('Projector lieferte einen Eintrag für eine andere Quelle.');
            }
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * Gleich eine Quelle mit den gelieferten Einträgen ab.
     *
     * @param  list<CalendarEntryData>  $entries  Gewünschte Einträge.
     */
    private function syncSource(string $sourceType, string $sourceId, array $entries, bool $dryRun): ProjectionResult
    {
        $inserted = 0;
        $updated = 0;
        $deleted = 0;
        $unchanged = 0;

        $this->transaction(function () use ($sourceType, $sourceId, $entries, $dryRun, &$inserted, &$updated, &$deleted, &$unchanged): void {
            /** @var list<CalendarEntry> $existing */
            $existing = CalendarEntry::query()
                ->where('source_type', $sourceType)
                ->where('source_id', $sourceId)
                ->lockForUpdate()
                ->get()
                ->all();
            $existingByKey = [];
            foreach ($existing as $row) {
                $existingByKey[$this->entryKey($row->source_key)] = $row;
            }

            $desiredKeys = [];
            foreach ($entries as $data) {
                $key = $this->entryKey($data->sourceKey);
                $desiredKeys[$key] = true;
                $row = $existingByKey[$key] ?? null;
                if ($row === null) {
                    $inserted++;
                    if (! $dryRun) {
                        $entry = new CalendarEntry;
                        $entry->applyData($data);
                        $entry->revision = 1;
                        $entry->save();
                        $this->syncRelations($entry, $data);
                        $this->recordChange($entry, CalendarEntryChange::TYPE_CREATED);
                    }

                    continue;
                }
                if ($row->content_hash === $data->contentHash()) {
                    $unchanged++;

                    continue;
                }
                $updated++;
                if (! $dryRun) {
                    $before = $row->getAttributes();
                    $row->applyData($data);
                    $row->revision++;
                    $row->save();
                    $this->syncRelations($row, $data);
                    $changed = [];
                    foreach ($row->getAttributes() as $key => $value) {
                        if (! array_key_exists($key, $before) || $before[$key] !== $value) {
                            $changed[] = $key;
                        }
                    }
                    $this->recordChange($row, CalendarEntryChange::TYPE_UPDATED, $changed);
                }
            }

            foreach ($existingByKey as $key => $row) {
                if (isset($desiredKeys[$key])) {
                    continue;
                }
                $deleted++;
                if (! $dryRun) {
                    $this->recordChange($row, CalendarEntryChange::TYPE_DELETED);
                    $row->delete();
                }
            }
        });

        return new ProjectionResult($inserted, $updated, $deleted, $unchanged);
    }

    /**
     * Entfernt Einträge eines Quelltyps, die der Projector nicht mehr liefert.
     *
     * @param  array<string, array<string, CalendarEntryData>>  $desired  Gewünschte Einträge nach Quelle und Schlüssel.
     */
    private function deleteStaleEntries(string $sourceType, array $desired): ProjectionResult
    {
        $deleted = 0;
        $entries = CalendarEntry::query()->where('source_type', $sourceType)->get();
        $this->transaction(function () use ($entries, $desired, &$deleted): void {
            foreach ($entries as $entry) {
                if (isset($desired[$entry->source_id][$entry->source_key])) {
                    continue;
                }
                $deleted++;
                $this->recordChange($entry, CalendarEntryChange::TYPE_DELETED);
                $entry->delete();
            }
        });

        return new ProjectionResult(deleted: $deleted);
    }

    /**
     * Zählt veraltete Einträge eines Quelltyps im Prüfmodus.
     *
     * @param  array<string, array<string, CalendarEntryData>>  $desired  Gewünschte Einträge nach Quelle und Schlüssel.
     */
    private function countStaleEntries(string $sourceType, array $desired): ProjectionResult
    {
        $deleted = CalendarEntry::query()
            ->where('source_type', $sourceType)
            ->get()
            ->filter(static fn (CalendarEntry $entry): bool => ! isset($desired[$entry->source_id][$entry->source_key]))
            ->count();

        return new ProjectionResult(deleted: $deleted);
    }

    /**
     * Stellt sicher, dass ein Eintrag zum erwarteten Quellalias gehört.
     */
    private function assertEntryMatchesType(CalendarEntryData $entry, string $sourceType): void
    {
        if ($entry->sourceType !== $sourceType) {
            throw new RuntimeException('Projector lieferte Eintrag für fremden Quelltyp '.$entry->sourceType.'.');
        }
    }

    /**
     * Schreibt einen append-only Historieneintrag inklusive Tombstone.
     *
     * @param  list<string>|null  $changedFields  Geänderte Attributnamen.
     */
    private function recordChange(CalendarEntry $entry, string $type, ?array $changedFields = null): void
    {
        CalendarEntryChange::query()->create([
            'entry_uuid' => $entry->uuid,
            'source_type' => $entry->source_type,
            'source_id' => $entry->source_id,
            'source_key' => $entry->source_key,
            'change_type' => $type,
            'revision' => $entry->revision,
            'changed_fields' => $changedFields,
            'occurred_at' => now(),
        ]);
    }

    /**
     * Synchronisiert die Pivot-Beziehungen eines projizierten Eintrags.
     */
    private function syncRelations(CalendarEntry $entry, CalendarEntryData $data): void
    {
        $entry->users()->detach();
        foreach ($data->participants as $participant) {
            $entry->users()->attach($participant['id'], ['role' => $participant['role']]);
        }
        $entry->cities()->sync($data->cityIds);
        $entry->locations()->sync($data->locationIds);
        $entry->tags()->sync($data->tagIds);
    }

    /**
     * Normalisiert den Quellschlüssel für den Abgleich.
     */
    private function entryKey(string $sourceKey): string
    {
        return $sourceKey;
    }

    /**
     * Führt eine Transaktion mit geprüften Fachausnahmen aus dem Rumpf aus.
     *
     * @param-immediately-invoked-callable $callback Transaktionsrumpf.
     *
     * @param  Closure(): void  $callback  Callback, der innerhalb der Transaktion läuft.
     */
    private function transaction(Closure $callback): void
    {
        DB::transaction($callback);
    }
}
