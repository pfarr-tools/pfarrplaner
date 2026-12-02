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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Calendars\SyncEngines;

use App\Calendars\AbstractCalendar;
use App\Calendars\AbstractCalendarItem;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Calendar\External\CalendarConnectionEntry;
use App\Models\Leave\Absence;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Class AbstractSyncEngine
 */
abstract class AbstractSyncEngine
{
    protected string $prefix = '';

    public const AUTO_WARNING = '<p><small>Bitte beachte: Dies ist ein automatisch vom Pfarrplaner erzeugter Eintrag. Änderungen können jederzeit ohne Vorwarnungen vom Pfarrplaner überschrieben werden.</small></p>';

    /** @var CalendarConnection */
    protected $calendarConnection = null;

    /** @var AbstractCalendar */
    protected $calendar = null;

    /**
     * Initialisiert die Synchronisation mit der zu verwendenden Kalenderverbindung.
     *
     * @param  CalendarConnection  $calendarConnection  Verbindung, deren Einträge synchronisiert werden.
     */
    public function __construct(CalendarConnection $calendarConnection)
    {
        $this->setCalendarConnection($calendarConnection);
    }

    /**
     * Liefert das Präfix, das erzeugten Kalendereinträgen vorangestellt wird.
     *
     * @return string Präfix zur Kennzeichnung der von Pfarrplaner stammenden Einträge.
     */
    public function getPrefix(): string
    {
        return $this->prefix;
    }

    /**
     * Setzt das Präfix für neu erzeugte Kalendereinträge.
     *
     * @param  string  $prefix  Präfix, das künftigen Einträgen vorangestellt wird.
     */
    public function setPrefix(string $prefix): void
    {
        $this->prefix = $prefix;
    }

    /**
     * Liefert die Kalenderverbindung, über die synchronisiert wird.
     *
     * @return CalendarConnection|null Aktive Verbindung oder null, falls noch keine gesetzt ist.
     */
    public function getCalendarConnection(): ?CalendarConnection
    {
        return $this->calendarConnection;
    }

    /**
     * Hinterlegt die Kalenderverbindung für alle folgenden Synchronisationsläufe.
     *
     * @param  CalendarConnection  $calendarConnection  Verbindung mit Zugangsdaten und Optionen.
     */
    public function setCalendarConnection(CalendarConnection $calendarConnection): void
    {
        $this->calendarConnection = $calendarConnection;
    }

    /**
     * Liefert den externen Kalender, auf dem Einträge gelesen und geschrieben werden.
     *
     * @return AbstractCalendar|null Kalenderadapter oder null, solange keiner gesetzt ist.
     */
    public function getCalendar(): ?AbstractCalendar
    {
        return $this->calendar;
    }

    /**
     * Hinterlegt den Kalenderadapter, über den Einträge erzeugt, geändert und gelöscht werden.
     *
     * @param  AbstractCalendar  $calendar  Kalenderadapter des externen Systems.
     */
    public function setCalendar(AbstractCalendar $calendar): void
    {
        $this->calendar = $calendar;
    }

    /**
     * Sync a collection of services
     *
     * @param  Collection<int, Service>  $services  Services to synchronize.
     * @return void
     */
    public function syncServices(Collection $services)
    {
        /** @var Service $service */
        foreach ($services as $service) {
            $this->syncSingleService($service);
        }
    }

    /**
     * Synchronize a service and its configured additional events to the remote calendar.
     *
     * @param  Service  $service  Service providing the event dates and participants.
     * @return void
     */
    public function syncSingleService(Service $service)
    {
        $record = [
            'startDate' => $service->dateTime->copy()->format('Y-m-d H:i:s'),
            'endDate' => $service->dateTime->copy()->addHour()->format('Y-m-d H:i:s'),
            'title' => $service->titleTextWithParticipants(),
            'location' => $service->locationText(),
            'description' => '<p><a href="'
                .route('service.edit', $service->slug).'">'
                .'Im Pfarrplaner ansehen'
                .'</a></p><p></p>'
                .self::AUTO_WARNING,
            'categories' => ['Pfarrplaner', 'Gottesdienst'],
        ];

        if (count($service->funerals) > 0) {
            $record['categories'][] = 'Amtskalender: Seelsorge/Diakonie';
        } else {
            $record['categories'][] = 'Amtskalender: Gottesdienst/Taufe/Abendmahl';
        }

        $item = null;
        $entry = CalendarConnectionEntry::where('service_id', $service->id)->where(
            'calendar_connection_id',
            $this->calendarConnection->id
        )->first();
        if ($entry !== null) {
            Log::debug('Found entry reference #'.$entry->id.' --> external calendar event #'.$entry->foreign_id);
            $item = $this->calendar->find($entry->foreign_id);
        }

        /** @var AbstractCalendarItem $item */
        if ($item !== null) {
            /** @var int|string $itemId */
            $itemId = $item->getID();
            Log::debug('Updating existing external calendar event #'.$itemId, [$item]);
            $item->update($record);
        } else {
            // obsolete entry? (there's no associated item on the server)
            if ($entry !== null) {
                Log::error(
                    'Existing external calendar event #'.$entry->foreign_id.' not found, deleting reference'
                );
                $entry->delete();
            }
            Log::debug(
                'Creating new calendar item for service #'.$service->id.' on CalendarConnection #'.$this->calendarConnection->id
            );
            $item = $this->calendar->create($record);
            if ($item !== null) {
                $entry = CalendarConnectionEntry::create(
                    [
                        'calendar_connection_id' => $this->calendarConnection->id,
                        'service_id' => $service->id,
                        'foreign_id' => $item->getID(),
                    ]
                );
                /** @var int|string $itemId */
                $itemId = $item->getID();
                Log::debug('Calendar item created with #'.$itemId.', local reference entry #'.$entry->id);
            } else {
                Log::error(
                    'Failed to create calendar item for service #'.$service->id
                    .' on CalendarConnection #'.$this->calendarConnection->id,
                    [$record, $this->calendar->getLastError()]
                );
            }
        }

        // sync alternate (prep) dates:
        if ($this->calendarConnection->include_alternate) {
            foreach ([$service->weddings, $service->funerals, $service->baptisms] as $collection) {
                if (count($collection) > 0) {
                    foreach ($collection as $collectionItem) {
                        $result = $collectionItem->getAdditionalEvents([
                            'include_rite_anniversaries' => $this->calendarConnection->include_rite_anniversaries,
                        ]);
                        if ($result !== null) {
                            foreach ($result as $prepKey => $prepEvent) {
                                /** @var array<string, mixed> $prepEvent */
                                $this->syncSingleAlternateEvent($prepKey, $prepEvent);
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Sync a single alterante event
     *
     * @param  $key  Event key
     * @param  $record  Event data
     */
    /**
     * @param  string  $key  Remote event key.
     * @param  array<string, mixed>  $record  Event data.
     * @return void
     */
    public function syncSingleAlternateEvent($key, $record)
    {
        $entry = CalendarConnectionEntry::where('calendar_connection_id', $this->calendarConnection->id)
            ->where('alternate_key', $key)->first();
        if ($entry !== null) {
            $item = $this->calendar->find($entry->foreign_id);
        } else {
            $item = null;
        }
        if ($item !== null) {
            $item->update($record);
            /** @var int|string $itemId */
            $itemId = $item->getID();
            Log::debug(
                'Updated record #'.$itemId.' for alternate event #'.$key.' on CalendarConnection '.$this->calendarConnection->id
            );
        } else {
            if ($entry !== null) {
                Log::error(
                    'Existing external calendar event #'.$entry->foreign_id.' not found, deleting reference'
                );
                $entry->delete();
            }

            $item = $this->calendar->create($record);
            if ($item !== null) {
                $entry = CalendarConnectionEntry::create(
                    [
                        'calendar_connection_id' => $this->calendarConnection->id,
                        'service_id' => null,
                        'alternate_key' => $key,
                        'foreign_id' => $item->getID(),
                    ]
                );
                /** @var int|string $itemId */
                $itemId = $item->getID();
                Log::debug(
                    'Created record #'.$itemId.' for alternate event #'.$key.' on CalendarConnection '.$this->calendarConnection->id
                );
            } else {
                Log::error(
                    'Failed to create record for alternate event #'.$key.' on CalendarConnection '.$this->calendarConnection->id,
                    [$this->calendar->getLastError()],
                );
            }
        }
    }

    /**
     * Delete a single event by its connection entry
     */
    /**
     * @return void
     */
    public function deleteSingleEntry(CalendarConnectionEntry $entry)
    {
        if ($entry->service !== null) {
            $this->deleteSingleService($entry->service);
        } elseif ($entry->alternate_key !== null) {
            $this->deleteSingleAlternateEvent($entry->alternate_key);
        }
    }

    /**
     * Remove a service and its configured preparation/anniversary events from the external calendar.
     *
     * @param  Service  $service  Service whose synchronized entries are removed.
     * @return void
     */
    public function deleteSingleService(Service $service)
    {
        Log::debug(
            'Trying to delete service #'.$service->id.' on CalendarConnection #'.$this->calendarConnection->id
        );
        $entry = CalendarConnectionEntry::where('service_id', $service->id)->where(
            'calendar_connection_id',
            $this->calendarConnection->id
        )->first();
        if ($entry !== null) {
            Log::debug(
                'Found entry reference #'.$entry->id.' --> external calendar event #'.$entry->foreign_id
            );
            /** @var AbstractCalendarItem $item */
            $item = $this->calendar->find($entry->foreign_id);
            if ($item !== null) {
                Log::debug('Deleting existing external calendar event #'.$entry->foreign_id);
                $item->delete();
                $entry->delete();
            } else {
                Log::error(
                    'Existing external calendar event #'.$entry->foreign_id.' not found, deleting reference'
                );
                $entry->delete();
            }
        } else {
            Log::error('No corresponding entry reference found.');
        }

        // delete alternate (prep) dates:
        if ($this->calendarConnection->include_alternate) {
            foreach ([$service->weddings, $service->funerals, $service->baptisms] as $collection) {
                if (count($collection) > 0) {
                    foreach ($collection as $collectionItem) {
                        $result = $collectionItem->getAdditionalEvents([
                            'include_rite_anniversaries' => $this->calendarConnection->include_rite_anniversaries,
                        ]);
                        if ($result !== null) {
                            foreach ($result as $prepKey => $prepEvent) {
                                $this->deleteSingleAlternateEvent($prepKey);
                            }
                        }
                    }
                }
            }
        }
    }

    /**
     * Remove a single alternate event by its key
     */
    /**
     * @param  string  $key  Remote event key.
     * @return void
     */
    public function deleteSingleAlternateEvent($key)
    {
        $entry = CalendarConnectionEntry::where('calendar_connection_id', $this->calendarConnection->id)
            ->where('alternate_key', $key)->first();
        if ($entry !== null) {
            $this->calendar->delete($entry->foreign_id);
        }
    }

    /**
     * @return void
     */
    public function syncSingleAbsence(Absence $absence)
    {
        $user = $this->getCalendarConnection()?->user;
        if ($user === null) {
            return;
        }
        foreach ($absence->getCalendarEvent($user) as $key => $event) {
            /** @var array<string, mixed> $event */
            $this->syncSingleAlternateEvent($key, $event);
        }
    }

    /**
     * @return void
     */
    public function deleteSingleAbsence(Absence $absence)
    {
        $user = $this->getCalendarConnection()?->user;
        if ($user === null) {
            return;
        }
        foreach ($absence->getCalendarEvent($user) as $key => $event) {
            $this->deleteSingleAlternateEvent($key);
        }
    }
}
