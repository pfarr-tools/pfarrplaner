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

namespace App\CalDAV\Services;

use App\CalDAV\Data\CalDavSyncResult;
use App\CalDAV\Data\CalendarCollectionData;
use App\CalDAV\Data\CalendarObjectData;
use App\CalDAV\Exceptions\DavException;
use App\Models\Calendar\CalendarDavSyncSnapshot;
use App\Models\People\User;
use Illuminate\Support\Str;

/**
 * Berechnet inkrementelle CalDAV-Änderungen anhand persistierter Snapshots.
 */
class CalDavSyncService
{
    /**
     * Synchronisiert den aktuellen Objektbestand gegen einen optionalen Token.
     *
     * @param  list<CalendarObjectData>  $objects  Aktueller Kalenderbestand.
     */
    public function sync(
        CalendarCollectionData $calendar,
        User $user,
        array $objects,
        ?string $syncToken,
    ): CalDavSyncResult {
        $current = [];
        foreach ($objects as $object) {
            $current[$object->uri] = $object->etag;
        }
        if ($syncToken === null || $syncToken === '') {
            $token = $this->issueToken($calendar, $user, $current);

            return new CalDavSyncResult($objects, [], $token, true);
        }

        $snapshot = CalendarDavSyncSnapshot::query()
            ->where('token', $syncToken)
            ->where('user_id', $user->id)
            ->where('calendar_connection_id', $calendar->connectionId)
            ->first();
        if (! $snapshot instanceof CalendarDavSyncSnapshot
            || ($snapshot->expires_at !== null && $snapshot->expires_at->isPast())) {
            throw new DavException(403, '{DAV:}valid-sync-token', 'Sync-Token ist ungültig oder abgelaufen.');
        }
        $previous = $this->normalizeSnapshot($snapshot->snapshot);
        $changed = [];
        foreach ($objects as $object) {
            if (! isset($previous[$object->uri]) || $previous[$object->uri] !== $object->etag) {
                $changed[] = $object;
            }
        }
        $deleted = [];
        foreach (array_keys($previous) as $uri) {
            if (! array_key_exists($uri, $current)) {
                $deleted[] = $uri;
            }
        }
        $token = $this->issueToken($calendar, $user, $current);

        return new CalDavSyncResult($changed, $deleted, $token, false);
    }

    /**
     * Erstellt einen neuen Snapshot-Token und bereinigt abgelaufene Snapshots.
     *
     * @param  array<string, string>  $snapshot  Aktueller Objekt-Snapshot.
     */
    private function issueToken(CalendarCollectionData $calendar, User $user, array $snapshot): string
    {
        $days = config('caldav.sync_token_days', 30);
        $retention = is_numeric($days) ? max(1, (int) $days) : 30;
        $token = Str::random(64);

        CalendarDavSyncSnapshot::query()
            ->where('expires_at', '<', now())
            ->delete();
        CalendarDavSyncSnapshot::query()->create([
            'token' => $token,
            'user_id' => $user->id,
            'calendar_connection_id' => $calendar->connectionId,
            'snapshot' => $snapshot,
            'expires_at' => now()->addDays($retention),
        ]);

        return $token;
    }

    /**
     * Normalisiert einen gespeicherten Snapshot zu einem String-Map.
     *
     * @param  array<string, mixed>  $snapshot  Gespeicherter Snapshot.
     * @return array<string, string>
     */
    private function normalizeSnapshot(array $snapshot): array
    {
        $normalized = [];
        foreach ($snapshot as $uri => $etag) {
            if (is_string($uri) && is_string($etag)) {
                $normalized[$uri] = $etag;
            }
        }

        return $normalized;
    }
}
