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
use App\CalDAV\Data\DavPaths;
use App\CalDAV\Data\DavResource;
use App\CalDAV\Enums\DavResourceType;
use App\CalDAV\Exceptions\DavException;
use App\Models\People\User;

/**
 * Löst clientseitig übermittelte DAV-Pfade in typisierte Ressourcen auf.
 */
class ResourceResolver
{
    /**
     * Erzeugt den Resolver mit dem Kalenderkatalog.
     */
    public function __construct(private readonly CalendarCatalogService $catalog) {}

    /**
     * Löst einen Pfad innerhalb der virtuellen CalDAV-Hierarchie auf.
     */
    public function resolve(User $user, string $path): DavResource
    {
        $segments = $this->segments($path);
        if ($segments === null || $segments === [] || $segments[0] !== 'dav') {
            throw new DavException(404, null, 'DAV-Ressource nicht gefunden.');
        }
        $email = $this->email($user);
        if (count($segments) === 1) {
            return new DavResource(DavResourceType::ROOT, DavPaths::root(), 'Pfarrplaner');
        }
        if ($segments[1] === 'principals') {
            if (count($segments) !== 3 || $segments[2] !== $email) {
                throw new DavException(404, null, 'Principal nicht gefunden.');
            }

            return new DavResource(
                DavResourceType::PRINCIPAL,
                DavPaths::principal($email),
                $this->displayName($user),
                $email,
            );
        }
        if ($segments[1] !== 'calendars' || count($segments) < 3 || count($segments) > 5) {
            throw new DavException(404, null, 'DAV-Ressource nicht gefunden.');
        }
        if ($segments[2] !== $email) {
            throw new DavException(404, null, 'Kalender nicht gefunden.');
        }
        if (count($segments) === 3) {
            return new DavResource(
                DavResourceType::CALENDAR_HOME,
                DavPaths::calendarHome($email),
                'Kalender',
                $email,
            );
        }
        $calendar = $this->catalog->findCalendar($user, $segments[3]);
        if (! $calendar instanceof CalendarCollectionData) {
            throw new DavException(404, null, 'Kalender nicht gefunden.');
        }
        if (count($segments) === 4) {
            return new DavResource(
                DavResourceType::CALENDAR,
                DavPaths::calendar($email, $calendar->slug),
                $calendar->title,
                $email,
                $calendar,
            );
        }
        $object = $this->catalog->findObject($user, $calendar, $segments[4]);
        if ($object === null) {
            throw new DavException(404, null, 'Kalenderobjekt nicht gefunden.');
        }

        return new DavResource(
            DavResourceType::OBJECT,
            DavPaths::object($email, $calendar->slug, $object->uri),
            $object->uri,
            $email,
            $calendar,
            $object,
        );
    }

    /**
     * Liefert direkte Kinder einer Collection für Depth-1-Anfragen.
     *
     * @return list<DavResource>
     */
    public function children(User $user, DavResource $resource): array
    {
        $email = $this->email($user);
        if ($resource->type === DavResourceType::ROOT) {
            return [
                new DavResource(DavResourceType::PRINCIPAL, DavPaths::principal($email), $this->displayName($user), $email),
                new DavResource(DavResourceType::CALENDAR_HOME, DavPaths::calendarHome($email), 'Kalender', $email),
            ];
        }
        if ($resource->type === DavResourceType::PRINCIPAL) {
            return [new DavResource(DavResourceType::CALENDAR_HOME, DavPaths::calendarHome($email), 'Kalender', $email)];
        }
        if ($resource->type === DavResourceType::CALENDAR_HOME) {
            return array_map(
                static fn (CalendarCollectionData $calendar): DavResource => new DavResource(
                    DavResourceType::CALENDAR,
                    DavPaths::calendar($email, $calendar->slug),
                    $calendar->title,
                    $email,
                    $calendar,
                ),
                $this->catalog->calendarsFor($user),
            );
        }
        if ($resource->type === DavResourceType::CALENDAR && $resource->calendar instanceof CalendarCollectionData) {
            return array_map(
                static fn (CalendarObjectData $object): DavResource => new DavResource(
                    DavResourceType::OBJECT,
                    DavPaths::object($email, $resource->calendar->slug, $object->uri),
                    $object->uri,
                    $email,
                    $resource->calendar,
                    $object,
                ),
                $this->catalog->objectsFor($user, $resource->calendar),
            );
        }

        return [];
    }

    /**
     * Zerlegt und bereinigt einen URL-Pfad in sichere Segmente.
     *
     * @return list<string>|null Segmente oder null bei ungültigem Pfad.
     */
    private function segments(string $path): ?array
    {
        $path = parse_url($path, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return [];
        }
        $segments = explode('/', $trimmed);
        $decoded = [];
        foreach ($segments as $segment) {
            if ($segment === '') {
                return null;
            }
            $value = rawurldecode($segment);
            if ($value === '' || $value === '.' || $value === '..' || str_contains($value, '/') || str_contains($value, '\\')) {
                return null;
            }
            $decoded[] = $value;
        }

        return $decoded;
    }

    /**
     * Liefert die E-Mail-Adresse des Kontos.
     */
    private function email(User $user): string
    {
        return (string) ($user->email ?? '');
    }

    /**
     * Liefert einen lesbaren Anzeigenamen des Kontos.
     */
    private function displayName(User $user): string
    {
        $name = $user->fullName();

        return is_string($name) && $name !== '' ? $name : $this->email($user);
    }
}
