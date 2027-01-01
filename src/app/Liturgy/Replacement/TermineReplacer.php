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

namespace App\Liturgy\Replacement;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Imports\EventCalendarImport;
use App\Imports\OPEventsImport;
use App\Models\Calendar\Occurence;
use App\Models\People\User;
use App\Models\Service;
use App\Tools\StringTool;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Ersetzt den Platzhalter für Termine durch eine Vorschau der Gottesdienste und Veranstaltungen der kommenden Woche.
 *
 * Bestattungen werden aus der Vorschau ausgeschlossen.
 */
class TermineReplacer extends AbstractReplacer
{
    protected $description = 'Setzt automatisch die tagesaktuelle Terminvorschau ein.';

    /**
     * Erzeugt die Terminvorschau vom Gottesdiensttag bis zum nächsten Sonntag.
     *
     * Kalender und Gemeindetermine werden mit den Gottesdiensten der Stadt zusammengeführt.
     *
     * @return string Termintext mit Zeilenumbrüchen
     */
    protected function getReplacementText(): string
    {
        $service = $this->service;
        $serviceDate = $service->trueDate();
        $city = $service->city;
        if ($city === null) {
            return '';
        }
        $lastWeek = Carbon::parse($serviceDate->format('Y-m-d').' last Sunday');
        $nextWeek = Carbon::parse($serviceDate->format('Y-m-d').' next Sunday');
        $eventQuery = app(CalendarEventQueryService::class);
        $actor = Auth::user();
        $context = app(CalendarAccessService::class)->forUser($actor instanceof User ? $actor : null);
        $cityId = $city->getKey();
        $currentServiceId = $service->getKey();
        $services = new Collection;
        if (is_int($cityId) || is_string($cityId)) {
            $occurrences = $eventQuery->occurrences(
                new CalendarQuery(
                    start: CarbonImmutable::instance($serviceDate)->utc(),
                    end: CarbonImmutable::instance($nextWeek)->utc()->addSecond(),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                $context,
                serviceFilter: static function (Service $candidate) use ($currentServiceId): bool {
                    $candidateId = $candidate->getKey();

                    return $candidate->event_class === 'service'
                        && $candidate->funerals->isEmpty()
                        && (! (is_int($currentServiceId) || is_string($currentServiceId))
                            || ! (is_int($candidateId) || is_string($candidateId))
                            || (string) $candidateId !== (string) $currentServiceId);
                },
                displayableAt: CarbonImmutable::instance($serviceDate),
            );
            foreach ($occurrences as $occurrence) {
                if (! $occurrence instanceof Occurence) {
                    continue;
                }
                $event = $occurrence->event;
                if ($event instanceof Service) {
                    $services->push($event);
                }
            }
        }

        $events = [];

        $calendar = new EventCalendarImport($city->public_events_calendar_url);
        $events = $calendar->mix($events, $serviceDate, $nextWeek, true);

        $events = Service::mix($events, $services, $serviceDate, $nextWeek);

        $op = new OPEventsImport($city);
        $events = $op->mix($events, $serviceDate, $nextWeek);

        $text = '';

        $ctr = 0;
        $lastDay = $nextWeek->format('Ymd');
        /** @var array<array-key, array{start: Carbon, allDay: bool, title: string, place: string}|Service> $eventsArray */
        foreach ($events as $eventsArray) {
            foreach ($eventsArray as $event) {
                /** @var Carbon $eventStart */
                $eventStart = is_array($event) ? $event['start'] : $event->trueDate();
                $dateFormat = $ctr !== 0 ? 'dddd, D. MMMM' : 'dddd, D. MMMM YYYY';
                $done = false;

                if (is_array($event)) {
                    if ($serviceDate->format('Ymd') == $eventStart->format('Ymd')) {
                        if ($event['allDay']) {
                            $text .= $this->renderParagraph($event['title']);
                            $done = true;
                        }
                    }
                }

                if (! $done) {
                    if ($lastDay != $eventStart->format('Ymd')) {
                        $text .= $this->renderParagraph();
                        if ($nextWeek->format('Ymd') == $eventStart->format('Ymd')) {
                            $text .= $this->renderParagraph('Vorschau');
                        }

                        $text .= $this->renderParagraph(
                            ($serviceDate->format('Ymd') == $eventStart->format('Ymd')) ?
                                'Heute' : Carbon::parse($eventStart)->setTimezone('Europe/Berlin')->isoFormat($dateFormat)
                        );
                    }

                    if (is_array($event)) {
                        $eventTime = Carbon::parse($eventStart)->setTimezone('Europe/Berlin')->format('H.i').' Uhr';
                        $text .= $this->renderParagraph(
                            (isset($event['allDay']) && $event['allDay']) ? '' : $eventTime."\t".trim(
                                StringTool::sanitizeXMLString(
                                    $event['title']
                                ).' ('.StringTool::sanitizeXMLString($event['place']).')'
                            )
                        );
                    } else {
                        $description = $event->descriptionText();
                        $description = $description !== '' ? ' mit '.$description : '';
                        // take care of ampersands
                        $description = (string) preg_replace('/&(?![A-Za-z0-9#]{1,7};)/', '&amp;', $description);
                        $text .= $this->renderParagraph(
                            $event->timeText(true, '.')."\t".trim(
                                (string) ($event->title ?: 'Gottesdienst').$description.' ('.$event->locationText().')'
                            )
                        );

                        // add children's church
                        if ($event->cc === true) {
                            $childChurchStart = Carbon::createFromFormat(
                                'Y-m-d H:i',
                                $event->trueDate()->format('Y-m-d').' '.(string) ($event->cc_alt_time ?? $event->time)
                            );
                            if ($childChurchStart !== null) {
                                $text .= $this->renderParagraph(
                                    $childChurchStart->isoFormat('HH.mm \U\h\r')."\t".'Kinderkirche'.' ('.(string) ($event->cc_location ?? $event->locationText()).')'
                                );
                            }
                        }
                    }

                    if ((isset($event['allDay']) && (bool) $event['allDay'])) {
                        $text .= $this->renderParagraph();
                    }

                    $lastDay = $eventStart->format('Ymd');
                }

                $ctr++;
            }
        }

        return $text;
    }
}
