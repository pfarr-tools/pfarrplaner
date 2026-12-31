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

use App\CalDAV\Data\CalendarCollectionData;
use App\CalDAV\Data\CalendarObjectData;
use App\Models\Calendar\CalendarDefinition;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use Illuminate\Support\Str;

/**
 * Liefert die Kalender und Kalenderobjekte eines Kalenderkontos.
 *
 * Die fachlichen Regeln der bestehenden CalendarConnection bleiben die
 * Quelle der Wahrheit; die Ergebnisse werden unveränderlich in typisierte
 * DTOs überführt.
 */
class CalendarCatalogService
{
    /**
     * Erzeugt den Katalog mit dem Objektgenerator auf Basis des Read Models.
     */
    public function __construct(private readonly CalDavObjectService $objects) {}

    /**
     * Liefert alle Kalender-Connections eines Kontos als Metadaten.
     *
     * @return list<CalendarCollectionData>
     */
    public function calendarsFor(User $user): array
    {
        $calendars = [];
        foreach ($user->calendarConnections()->with('definition')->get() as $connection) {
            $connectionId = $connection->getKey();
            if (! is_int($connectionId) && ! is_string($connectionId)) {
                continue;
            }
            $slugs = $this->slugsFor($connection);
            foreach ($slugs as $slug) {
                $calendars[] = new CalendarCollectionData(
                    (int) $connectionId,
                    $slug,
                    (string) $connection->title,
                    $this->textOrNull($connection->definition?->description),
                    $this->textOrNull($connection->definition?->color),
                );
            }
        }
        usort($calendars, static fn (CalendarCollectionData $a, CalendarCollectionData $b): int => $a->slug <=> $b->slug);

        return $calendars;
    }

    /**
     * Sucht einen Kalender eines Kontos anhand seines stabilen Slugs.
     */
    public function findCalendar(User $user, string $slug): ?CalendarCollectionData
    {
        foreach ($this->calendarsFor($user) as $calendar) {
            if ($calendar->slug === $slug) {
                return $calendar;
            }
        }

        return null;
    }

    /**
     * Liefert alle Kalenderobjekte eines Kalenders in deterministischer Reihenfolge.
     *
     * @return list<CalendarObjectData>
     */
    public function objectsFor(User $user, CalendarCollectionData $calendar): array
    {
        $connection = CalendarConnection::query()
            ->where('user_id', $user->id)
            ->whereKey($calendar->connectionId)
            ->first();
        if (! $connection instanceof CalendarConnection) {
            return [];
        }

        return $this->objects->objectsFor($user, $connection);
    }

    /**
     * Findet ein einzelnes Kalenderobjekt innerhalb eines Kalenders.
     */
    public function findObject(User $user, CalendarCollectionData $calendar, string $uri): ?CalendarObjectData
    {
        foreach ($this->objectsFor($user, $calendar) as $object) {
            if ($object->uri === $uri) {
                return $object;
            }
        }

        return null;
    }

    /**
     * Liefert einen ETag-ähnlichen Änderungsmarker für eine Collection.
     */
    public function ctag(User $user, CalendarCollectionData $calendar): string
    {
        $connection = CalendarConnection::query()
            ->where('user_id', $user->id)
            ->whereKey($calendar->connectionId)
            ->first();
        if (! $connection instanceof CalendarConnection) {
            return '';
        }
        $parts = [];
        foreach ($this->objects->objectsFor($user, $connection) as $object) {
            $parts[] = $object->uri.'|'.$object->etag.'|'.$object->lastModified;
        }

        return hash('sha256', implode('|', $parts).'|'.($connection->updated_at?->toIso8601String() ?? ''));
    }

    /**
     * Liefert alle kompatiblen Slugs einer Connection.
     *
     * @return list<string>
     */
    private function slugsFor(CalendarConnection $connection): array
    {
        $slugs = [];
        $definition = $connection->definition;
        if ($definition instanceof CalendarDefinition && $definition->slug !== '') {
            $slugs[] = $definition->slug;
        }
        $legacySlug = Str::slug((string) $connection->title);
        if ($legacySlug !== '' && ! in_array($legacySlug, $slugs, true)) {
            $slugs[] = $legacySlug;
        }
        if ($slugs === []) {
            $slugs[] = 'kalender';
        }

        return $slugs;
    }

    /**
     * Normalisiert optionale Textfelder.
     */
    private function textOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
