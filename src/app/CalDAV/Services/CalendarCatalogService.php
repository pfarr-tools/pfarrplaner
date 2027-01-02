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
use Carbon\CarbonImmutable;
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
     * @param  CarbonImmutable|null  $rangeStart  Optionaler Beginn des Zeitraums.
     * @param  CarbonImmutable|null  $rangeEnd  Optionales Ende des Zeitraums.
     * @return list<CalendarObjectData>
     */
    public function objectsFor(
        User $user,
        CalendarCollectionData $calendar,
        ?CarbonImmutable $rangeStart = null,
        ?CarbonImmutable $rangeEnd = null,
    ): array {
        $connection = $this->connectionFor($user, $calendar);
        if (! $connection instanceof CalendarConnection) {
            return [];
        }

        return $this->objects->objectsFor($user, $connection, $rangeStart, $rangeEnd);
    }

    /**
     * Liefert eine gebündelte Auswahl von Kalenderobjekten anhand ihrer URIs.
     *
     * @param  list<string>  $uris  Angeforderte Objekt-URIs.
     * @return list<CalendarObjectData>
     */
    public function objectsForUris(User $user, CalendarCollectionData $calendar, array $uris): array
    {
        $connection = $this->connectionFor($user, $calendar);
        if (! $connection instanceof CalendarConnection) {
            return [];
        }

        return $this->objects->objectsForUris($user, $connection, $uris);
    }

    /**
     * Findet ein einzelnes Kalenderobjekt innerhalb eines Kalenders.
     */
    public function findObject(User $user, CalendarCollectionData $calendar, string $uri): ?CalendarObjectData
    {
        $connection = $this->connectionFor($user, $calendar);
        if (! $connection instanceof CalendarConnection) {
            return null;
        }

        return $this->objects->objectForUri($user, $connection, $uri);
    }

    /**
     * Liefert einen ETag-ähnlichen Änderungsmarker für eine Collection.
     *
     * @param  list<CalendarObjectData>|null  $objects  Optional bereits erzeugte Objekte.
     */
    public function ctag(User $user, CalendarCollectionData $calendar, ?array $objects = null): string
    {
        $connection = $this->connectionFor($user, $calendar);
        if (! $connection instanceof CalendarConnection) {
            return '';
        }
        $objects ??= $this->objects->objectsFor($user, $connection);
        $parts = [];
        foreach ($objects as $object) {
            $parts[] = $object->uri.'|'.$object->etag.'|'.$object->lastModified;
        }

        return hash('sha256', implode('|', $parts).'|'.($connection->updated_at?->toIso8601String() ?? ''));
    }

    /**
     * Suche die autorisierte Verbindung zu einem Kalender eines Kontos.
     */
    private function connectionFor(User $user, CalendarCollectionData $calendar): ?CalendarConnection
    {
        $connection = CalendarConnection::query()
            ->where('user_id', $user->id)
            ->whereKey($calendar->connectionId)
            ->first();

        return $connection instanceof CalendarConnection ? $connection : null;
    }

    /**
     * Liefert die stabile Collection-Kennung einer Connection.
     *
     * Eine vorhandene Definition besitzt bereits den bei der Migration
     * übernommenen Legacy-Slug. Ein zusätzlicher dynamischer Titel-Slug würde
     * denselben Kalender mehrfach in der Discovery anzeigen und beim Client
     * doppelte Termine erzeugen.
     *
     * @return list<string>
     */
    private function slugsFor(CalendarConnection $connection): array
    {
        $definition = $connection->definition;
        if ($definition instanceof CalendarDefinition && trim($definition->slug) !== '') {
            return [$definition->slug];
        }
        $legacySlug = Str::slug((string) $connection->title);

        return $legacySlug !== '' ? [$legacySlug] : ['kalender'];
    }

    /**
     * Normalisiert optionale Textfelder.
     */
    private function textOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
