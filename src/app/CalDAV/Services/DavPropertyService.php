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
use App\CalDAV\Data\DavNamespaces;
use App\CalDAV\Data\DavPaths;
use App\CalDAV\Data\DavProperty;
use App\CalDAV\Data\DavPropertyName;
use App\CalDAV\Data\DavResource;
use App\CalDAV\Enums\DavResourceType;
use App\CalDAV\Enums\PropfindMode;
use App\Models\People\User;

/**
 * Erzeugt die verfügbaren WebDAV-/CalDAV-Eigenschaften je Ressource.
 */
class DavPropertyService
{
    /**
     * Erzeugt den Eigenschaftsdienst mit Katalog und Sync-Dienst.
     */
    public function __construct(
        private readonly CalendarCatalogService $catalog,
        private readonly CalDavSyncService $sync,
    ) {}

    /**
     * Wählt Eigenschaften gemäß PROPFIND-Modus aus.
     *
     * Zustandsabhängige Collection-Eigenschaften werden erst berechnet, wenn
     * sie tatsächlich angefordert werden. Dadurch vermeidet eine
     * Kalender-Home-Discovery unnötige Serialisierung aller Kalenderobjekte.
     *
     * @param  list<DavPropertyName>  $requested  Angeforderte Eigenschaften.
     * @return array{properties: list<DavProperty>, notFound: list<DavPropertyName>}
     */
    public function select(DavResource $resource, User $user, array $requested, PropfindMode $mode): array
    {
        $available = $this->available($resource, $user);
        $ctagKey = $this->calendarserverKey('getctag');
        $syncTokenKey = $this->davKey('sync-token');
        $isCalendar = $resource->type === DavResourceType::CALENDAR
            && $resource->calendar instanceof CalendarCollectionData;

        if ($mode === PropfindMode::PROPNAME) {
            $properties = [];
            foreach ($available as $property) {
                $properties[] = DavProperty::blank($property->name);
            }
            if ($isCalendar) {
                $properties[] = DavProperty::blank($this->calendarserver('getctag'));
                $properties[] = DavProperty::blank($this->dav('sync-token'));
            }

            return ['properties' => $properties, 'notFound' => []];
        }
        if ($mode === PropfindMode::ALLPROP) {
            $properties = [];
            foreach ($available as $property) {
                if ($property->name->key() === $this->caldavKey('calendar-data')
                    || $property->name->key() === $syncTokenKey) {
                    continue;
                }
                $properties[] = $property;
            }
            if ($isCalendar) {
                $state = $this->calendarState($resource, $user, true, false);
                if (isset($state[$ctagKey])) {
                    $properties[] = $state[$ctagKey];
                }
            }

            return ['properties' => $properties, 'notFound' => []];
        }

        $needsCtag = false;
        $needsSyncToken = false;
        foreach ($requested as $name) {
            $key = $name->key();
            if ($isCalendar && $key === $ctagKey) {
                $needsCtag = true;
            }
            if ($isCalendar && $key === $syncTokenKey) {
                $needsSyncToken = true;
            }
        }
        $state = $isCalendar && ($needsCtag || $needsSyncToken)
            ? $this->calendarState($resource, $user, $needsCtag, $needsSyncToken)
            : [];

        $properties = [];
        $notFound = [];
        foreach ($requested as $name) {
            $key = $name->key();
            if ($isCalendar && isset($state[$key])) {
                $properties[] = $state[$key];

                continue;
            }
            $property = $available[$key] ?? null;
            if ($property instanceof DavProperty) {
                $properties[] = $property;
            } else {
                $notFound[] = $name;
            }
        }

        return ['properties' => $properties, 'notFound' => $notFound];
    }

    /**
     * Liefert alle ohne Collection-Zustand verfügbaren Eigenschaften.
     *
     * @return array<string, DavProperty>
     */
    public function available(DavResource $resource, User $user): array
    {
        $email = (string) ($user->email ?? '');
        $principalHref = DavPaths::principal($email);
        $properties = [
            $this->davKey('displayname') => DavProperty::text($this->dav('displayname'), $resource->displayName),
            $this->davKey('current-user-principal') => DavProperty::href($this->dav('current-user-principal'), $principalHref),
            $this->davKey('principal-URL') => DavProperty::href($this->dav('principal-URL'), $principalHref),
            $this->davKey('owner') => DavProperty::href($this->dav('owner'), $principalHref),
            $this->davKey('current-user-privilege-set') => DavProperty::privileges($this->dav('current-user-privilege-set'), ['read']),
        ];
        $properties[$this->davKey('resourcetype')] = match ($resource->type) {
            DavResourceType::ROOT, DavResourceType::CALENDAR_HOME => DavProperty::elements($this->dav('resourcetype'), [$this->davKey('collection')]),
            DavResourceType::PRINCIPAL => DavProperty::elements($this->dav('resourcetype'), [$this->davKey('principal')]),
            DavResourceType::CALENDAR => DavProperty::elements($this->dav('resourcetype'), [$this->davKey('collection'), $this->caldavKey('calendar')]),
            DavResourceType::OBJECT => DavProperty::elements($this->dav('resourcetype'), []),
        };
        if ($resource->type === DavResourceType::PRINCIPAL) {
            $properties[$this->caldavKey('calendar-home-set')] = DavProperty::href($this->caldav('calendar-home-set'), DavPaths::calendarHome($email));
            $properties[$this->caldavKey('calendar-user-address-set')] = DavProperty::href($this->caldav('calendar-user-address-set'), 'mailto:'.$email);
        }
        if ($resource->type === DavResourceType::CALENDAR_HOME) {
            $properties[$this->caldavKey('calendar-home-set')] = DavProperty::href($this->caldav('calendar-home-set'), DavPaths::calendarHome($email));
        }
        if ($resource->type === DavResourceType::CALENDAR && $resource->calendar instanceof CalendarCollectionData) {
            $calendar = $resource->calendar;
            $properties[$this->caldavKey('calendar-description')] = DavProperty::text(
                $this->caldav('calendar-description'),
                $calendar->description ?? '',
            );
            $properties[$this->caldavKey('supported-calendar-component-set')] = DavProperty::components(
                $this->caldav('supported-calendar-component-set'),
                ['VEVENT'],
            );
            if ($calendar->color !== null) {
                $properties[$this->icalKey('calendar-color')] = DavProperty::text($this->ical('calendar-color'), $calendar->color);
            }
            $properties[$this->davKey('supported-report-set')] = DavProperty::reports($this->dav('supported-report-set'), [
                $this->caldavKey('calendar-query'),
                $this->caldavKey('calendar-multiget'),
                $this->davKey('sync-collection'),
            ]);
        }
        if ($resource->type === DavResourceType::OBJECT && $resource->object instanceof CalendarObjectData) {
            $object = $resource->object;
            $properties[$this->davKey('getetag')] = DavProperty::text($this->dav('getetag'), $object->etag);
            $properties[$this->davKey('getlastmodified')] = DavProperty::text($this->dav('getlastmodified'), $object->lastModifiedHeader());
            $properties[$this->davKey('getcontenttype')] = DavProperty::text($this->dav('getcontenttype'), $object->contentType());
            $properties[$this->davKey('getcontentlength')] = DavProperty::text($this->dav('getcontentlength'), $object->size());
            $properties[$this->caldavKey('calendar-data')] = DavProperty::text($this->caldav('calendar-data'), $object->calendarData);
            $properties[$this->davKey('supported-report-set')] = DavProperty::reports($this->dav('supported-report-set'), [
                $this->caldavKey('calendar-query'),
                $this->caldavKey('calendar-multiget'),
            ]);
        }

        return $properties;
    }

    /**
     * Erzeugt die angeforderten Zustandseigenschaften einer Kalender-Collection.
     *
     * @return array<string, DavProperty>
     */
    private function calendarState(
        DavResource $resource,
        User $user,
        bool $withCtag,
        bool $withSyncToken,
    ): array {
        if (! $resource->calendar instanceof CalendarCollectionData) {
            return [];
        }
        if (! $withCtag && ! $withSyncToken) {
            return [];
        }
        $objects = $this->catalog->objectsFor($user, $resource->calendar);
        $properties = [];
        if ($withCtag) {
            $properties[$this->calendarserverKey('getctag')] = DavProperty::text(
                $this->calendarserver('getctag'),
                $this->catalog->ctag($user, $resource->calendar, $objects),
            );
        }
        if ($withSyncToken) {
            $properties[$this->davKey('sync-token')] = DavProperty::text(
                $this->dav('sync-token'),
                $this->sync->tokenFor($resource->calendar, $user, $objects),
            );
        }

        return $properties;
    }

    /**
     * Liefert einen Eigenschaftsnamen im DAV-Namespace.
     */
    private function dav(string $localName): DavPropertyName
    {
        return new DavPropertyName(DavNamespaces::DAV, $localName);
    }

    /**
     * Liefert einen Eigenschaftsnamen im CalDAV-Namespace.
     */
    private function caldav(string $localName): DavPropertyName
    {
        return new DavPropertyName(DavNamespaces::CALDAV, $localName);
    }

    /**
     * Liefert einen Eigenschaftsnamen im CalendarServer-Namespace.
     */
    private function calendarserver(string $localName): DavPropertyName
    {
        return new DavPropertyName(DavNamespaces::CALENDARSERVER, $localName);
    }

    /**
     * Liefert einen Eigenschaftsnamen im Apple-iCal-Namespace.
     */
    private function ical(string $localName): DavPropertyName
    {
        return new DavPropertyName(DavNamespaces::ICAL, $localName);
    }

    /**
     * Liefert den kanonischen Schlüssel einer DAV-Eigenschaft.
     */
    private function davKey(string $localName): string
    {
        return $this->dav($localName)->key();
    }

    /**
     * Liefert den kanonischen Schlüssel einer CalDAV-Eigenschaft.
     */
    private function caldavKey(string $localName): string
    {
        return $this->caldav($localName)->key();
    }

    /**
     * Liefert den kanonischen Schlüssel einer CalendarServer-Eigenschaft.
     */
    private function calendarserverKey(string $localName): string
    {
        return $this->calendarserver($localName)->key();
    }

    /**
     * Liefert den kanonischen Schlüssel einer Apple-iCal-Eigenschaft.
     */
    private function icalKey(string $localName): string
    {
        return $this->ical($localName)->key();
    }
}
