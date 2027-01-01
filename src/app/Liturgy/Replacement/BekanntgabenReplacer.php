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
 * Ersetzt den Platzhalter für Bekanntgaben durch Opferdank und eine Terminvorschau der laufenden Woche.
 *
 * Dazu werden Gottesdienste, Kalendertermine und Veranstaltungen der Kirchengemeinde kombiniert.
 */
class BekanntgabenReplacer extends AbstractReplacer
{
    protected $description = 'Setzt automatisch die tagesaktuellen Bekanntgaben ein.';

    /**
     * Erzeugt den Bekanntgabentext mit Opferdank, Spendenzweck und den Terminen bis zum nächsten Sonntag.
     *
     * Termine werden nach Tagen gruppiert; Kinderkirche wird als eigener Eintrag ausgegeben.
     *
     * @return string Bekanntgabentext mit Zeilenumbrüchen
     */
    protected function getReplacementText(): string
    {
        $service = $this->service;
        if ($service === null) {
            return '';
        }
        $city = $service->city;
        if ($city === null) {
            return '';
        }
        $reference = CarbonImmutable::instance($service->trueDate());
        $lastWeek = Carbon::createFromTimeString($reference->format('Y-m-d').' 0:00:00 last Sunday');
        $nextWeek = Carbon::createFromTimeString($reference->format('Y-m-d').' 0:00:00 next Sunday');
        $eventQuery = app(CalendarEventQueryService::class);
        $actor = Auth::user();
        $context = app(CalendarAccessService::class)->forUser($actor instanceof User ? $actor : null);
        $lastServices = $eventQuery->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: $reference->copy()->endOfDay()->utc()->addSecond(),
                sourceTypes: ['service'],
            ),
            $context,
            filter: static function (Service $candidate): bool {
                $amount = $candidate->getAttribute('offering_amount');

                return $candidate->event_class === 'service'
                    && is_scalar($amount)
                    && trim((string) $amount) !== '';
            },
            descending: true,
            limit: 10,
        );

        $lastServiceDate = null;
        $offeringAmount = 0;
        foreach ($lastServices as $lastService) {
            $serviceDate = $lastService->trueDate();
            if ($serviceDate === null) {
                continue;
            }
            $lastServiceDate ??= $serviceDate;
            if (! $serviceDate->equalTo($lastServiceDate)) {
                continue;
            }
            $x = trim(strtr((string) $lastService->offering_amount, [',' => '.', '€' => '']));
            if (is_numeric($x)) {
                $offeringAmount += (float) $x;
            }
        }

        $cityId = $city->getKey();
        $currentServiceId = $service->getKey();
        $services = new Collection;
        if (is_int($cityId) || is_string($cityId)) {
            $occurrences = $eventQuery->occurrences(
                new CalendarQuery(
                    start: $reference->copy()->utc(),
                    end: CarbonImmutable::instance($nextWeek)->utc()->addSecond(),
                    sourceTypes: ['service'],
                    cityIds: [$cityId],
                    visibilities: [CalendarEntryVisibility::PUBLIC],
                ),
                $context,
                serviceFilter: static function (Service $candidate) use ($currentServiceId): bool {
                    $candidateId = $candidate->getKey();

                    return $candidate->event_class === 'service'
                        && (! (is_int($currentServiceId) || is_string($currentServiceId))
                            || ! (is_int($candidateId) || is_string($candidateId))
                            || (string) $candidateId !== (string) $currentServiceId);
                },
                displayableAt: $reference,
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

        $calendar = new EventCalendarImport($city->public_events_calendar_url ?? '');
        $events = $calendar->mix($events, $service->trueDate(), $nextWeek, true);

        $events = Service::mix($events, $services, $service->trueDate(), $nextWeek);

        $op = new OPEventsImport($city);
        $events = $op->mix($events, $service->trueDate(), $nextWeek);

        $fmt = new \NumberFormatter('de_DE', \NumberFormatter::CURRENCY);

        $text = 'Herzlichen Dank für das Opfer der Gottesdienste vom '
            .($lastServiceDate?->format('d.m.Y') ?? '').' in Höhe von '
            .$fmt->formatCurrency($offeringAmount, 'EUR').'.'
            .PHP_EOL.PHP_EOL;

        $text .= 'Das heutige Opfer ist für folgenden Zweck bestimmt: '.$service->offeringGoal().PHP_EOL;

        $ctr = 0;
        $lastDay = $nextWeek->format('Ymd');
        foreach ($events as $eventsArray) {
            if (! is_array($eventsArray)) {
                continue;
            }
            foreach ($eventsArray as $event) {
                if (! is_array($event) && ! $event instanceof Service) {
                    continue;
                }

                $eventStart = is_array($event) ? ($event['start'] ?? null) : $event->date;
                if (! $eventStart instanceof \DateTimeInterface) {
                    continue;
                }
                $eventTitle = '';
                $eventPlace = '';
                if (is_array($event)) {
                    $title = $event['title'] ?? '';
                    $eventTitle = is_scalar($title) ? (string) $title : '';
                    $place = $event['place'] ?? '';
                    $eventPlace = is_scalar($place) ? (string) $place : '';
                }
                $dateFormat = $ctr > 0 ? 'dddd, D. MMMM' : 'dddd, D. MMMM YYYY';
                $done = false;

                if (is_array($event)) {
                    if ($service->trueDate()->format('Ymd') == $eventStart->format('Ymd')) {
                        if ((bool) ($event['allDay'] ?? false)) {
                            $text .= $this->renderParagraph($eventTitle);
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
                            ($service->trueDate()->format('Ymd') == $eventStart->format('Ymd')) ?
                                'Heute' : Carbon::parse($eventStart)->setTimezone('Europe/Berlin')->isoFormat($dateFormat)
                        );
                    }

                    if (is_array($event)) {
                        $eventTime = Carbon::parse($eventStart)->setTimezone('Europe/Berlin')->format('H.i').' Uhr';
                        $text .= $this->renderParagraph(
                            (isset($event['allDay']) && (bool) $event['allDay']) ? '' : $eventTime."\t".trim(
                                StringTool::sanitizeXMLString($eventTitle).' ('.StringTool::sanitizeXMLString($eventPlace).')'
                            )
                        );
                    } else {
                        $description = $event->descriptionText();
                        $description = is_scalar($description) ? (string) $description : '';
                        $description = $description !== '' ? ' mit '.$description : '';
                        // take care of ampersands
                        $description = (string) preg_replace('/&(?![A-Za-z0-9#]{1,7};)/', '&amp;', $description);
                        $timeText = $event->timeText(true, '.');
                        $serviceTitle = $event->title;
                        $serviceTitle = is_scalar($serviceTitle) ? (string) $serviceTitle : '';
                        $serviceTitle = $serviceTitle ?: 'Gottesdienst';
                        $location = $event->locationText();
                        $text .= $this->renderParagraph(
                            (is_scalar($timeText) ? (string) $timeText : '')."\t".trim(
                                $serviceTitle.$description.' ('.(is_scalar($location) ? (string) $location : '').')'
                            )
                        );

                        // add children's church
                        if ((bool) $event->cc) {
                            $startTime = $event->cc_alt_time ?? $event->time;
                            $startTime = is_scalar($startTime) ? (string) $startTime : '';
                            $childChurchStart = Carbon::createFromFormat(
                                'Y-m-d H:i',
                                $event->trueDate()->format('Y-m-d').' '.$startTime
                            );
                            if ($childChurchStart !== null) {
                                $childChurchLocation = $event->cc_location ?? $event->locationText();
                                $childChurchLocation = is_scalar($childChurchLocation) ? (string) $childChurchLocation : '';
                                $text .= $this->renderParagraph(
                                    $childChurchStart->isoFormat('HH.mm \U\h\r')."\t".'Kinderkirche'.' ('.$childChurchLocation.')'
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
