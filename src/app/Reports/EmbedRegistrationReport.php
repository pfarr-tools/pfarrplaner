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

/**
 * Created by PhpStorm.
 * User: Christoph Fischer
 * Date: 02.11.2019
 * Time: 12:30
 */

namespace App\Reports;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Http\CORS;
use App\Models\Seating\Booking;
use App\Models\Service;
use App\Support\Seating\BookingSeatAllocator;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\View\View;
use Inertia\Inertia;

/**
 * Class EmbedContactLookupReport
 */
class EmbedRegistrationReport extends AbstractEmbedReport
{
    /**
     * @var string
     */
    public $title = 'Anmeldung zu Gottesdiensten';

    /**
     * @var string
     */
    public $group = 'Website (Gemeindebaukasten)';

    /**
     * @var string
     */
    public $description = 'Erzeugt HTML-Code für die Einbindung einer Anmeldebox für Gottesdienste';

    /**
     * @var string
     */
    public $icon = 'fa fa-file-code';

    protected $inertia = true;

    /**
     * @return \Inertia\Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;

        return Inertia::render('Report/EmbedRegistration/Setup', compact('cities'));
    }

    /**
     * @return Application|Factory|View|string|\Inertia\Response
     */
    public function render(Request $request)
    {
        $request->validate(
            [
                'cors-origin' => 'required|url',
                'includeCities' => 'nullable',
                'includeCities.*' => 'nullable|exists:cities,id',
                'singleDay' => 'nullable|date',
                'singleService' => 'nullable|exists:services,id',
            ]
        );
        $includeCities = $request->input('includeCities', []);
        /** @var array<string> $includeCities */
        $includeCities = is_array($includeCities) ? $includeCities : [];
        $cities = implode(',', $includeCities);
        $corsOriginValue = $request->input('cors-origin');
        abort_unless(is_string($corsOriginValue), 400);
        $corsOrigin = CORS::formatUrl($corsOriginValue);
        $report = $this->getKey();
        $singleDay = $request->input('singleDay', '');
        if (! is_string($singleDay)) {
            $singleDay = '';
        }
        $singleService = $request->input('singleService', '');
        if ($singleDay != '') {
            $singleDay = $this->requireParsedDate(Carbon::createFromFormat('d.m.Y', $singleDay))->format('Y-m-d');
        }

        $url = route('report.embed', compact('report', 'cities', 'corsOrigin', 'singleDay', 'singleService'));
        $randomId = uniqid();

        $html = \Illuminate\Support\Facades\View::make('reports.embedregistration.render', compact('url', 'randomId'))->render();
        $title = 'HTML-Code für Onlineanmeldungen erstellen';

        return Inertia::render('Report/EmbedRegistration/Render', compact('html', 'title'));
    }

    /**
     * Zeigt die öffentliche Anmeldebox und legt bei einem Formularaufruf eine Buchung an.
     *
     * Kapazitätsprüfung und Anlage laufen unter der Datenbanksperre des
     * Gottesdienstes, damit parallele Anmeldungen keine Plätze doppelt vergeben.
     *
     * @param  Request  $request  Anfrage mit den Formulardaten der Anmeldung.
     * @return Response|Application|Factory|View|string Gerenderte Einbettung.
     */
    public function embed(Request $request)
    {
        $cities = $request->input('cities', []);
        if (! is_array($cities)) {
            $cities = is_string($cities) ? explode(',', $cities) : [];
        }

        $noScript = $request->input('noScript', 0);
        $singleService = $request->input('singleService', '');

        $singleDay = $request->input('singleDay', '');
        if (! is_string($singleDay)) {
            $singleDay = '';
        }
        if ($singleDay != '') {
            $start = $this->requireParsedDate(Carbon::createFromFormat('Y-m-d', $singleDay))->setTime(0, 0, 0);
            $end = $start->copy()->setTime((int) 23.59, 59);
        } else {
            $start = Carbon::now()->setTime(0, 0, 0);
            $end = $start->copy()->addMonth();
        }

        $errors = new MessageBag;
        $success = new MessageBag;

        if ($request->has('name')) {
            $validator = Validator::make(
                $request->all(),
                [
                    'name' => 'required|string',
                    'first_name' => 'required|string',
                    'contact' => 'required|string',
                    'email' => 'nullable|email',
                    'number' => 'required|int|min:1',
                    'service' => 'required|int:exists:services,id',
                ]
            );
            $errors = $validator->errors();
            /** @var array{service: int|string, number: int|string, service_id?: int, code?: string} $data */
            $data = $validator->getData();
            if (count($errors) == 0) {
                /** @var BookingSeatAllocator $allocator Sperrt den Gottesdienst für Prüfung und Anlage. */
                $allocator = app(BookingSeatAllocator::class);
                /** @var Booking|null $booking Reservierte Buchung oder null bei fehlender Kapazität. */
                $booking = $allocator->forService($data['service'], function (Service $service) use ($data): ?Booking {
                    if (! $service->getSeatFinder()->find((int) $data['number'])) {
                        return null;
                    }
                    $input = $data;
                    $input['service_id'] = $service->id;
                    $input['code'] = Booking::createCode();

                    return Booking::create($input);
                });
                if ($booking !== null) {
                    $message = (($data['number'] == 1) ? 'Ihr Platz wurde ' : $data['number'].' Plätze wurden ')
                        .'erfolgreich reserviert. Falls eine individuelle Platzvergabe erfolgt, erfahren Sie am Eingang, '
                        .'wo genau Sie sitzen.';
                    $success->add('success', $message);
                } else {
                    $message = ($data['number'] == 1 ? 'Leider konnte kein Platz für Sie reserviert werden.' : 'Leider konnten keine '.$data['number'].' zusammenhängendende Plätze für Sie reserviert werden.');
                    $errors->add('sorry', $message);
                }
            }
        }

        $cityIds = [];
        foreach ($cities as $cityId) {
            if (is_int($cityId) || is_string($cityId)) {
                $cityIds[] = $cityId;
            }
        }
        if ((bool) $singleService) {
            $query = new CalendarQuery(
                start: CarbonImmutable::instance($start)->utc(),
                end: CarbonImmutable::instance($end)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                sourceIds: [is_scalar($singleService) ? (string) $singleService : ''],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            );
        } else {
            $query = new CalendarQuery(
                start: CarbonImmutable::instance($start)->utc(),
                end: CarbonImmutable::instance($end)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: $cityIds,
                visibilities: [CalendarEntryVisibility::PUBLIC],
            );
        }
        $occurrences = app(CalendarEventQueryService::class)->occurrences(
            $query,
            CalendarAccessContext::guest(),
            serviceFilter: static fn (Service $service): bool => $service->event_class === 'service'
                && ((bool) $singleService || (bool) $service->needs_reservations),
        );

        $services = [];
        foreach ($occurrences as $occurrence) {
            $service = $occurrence->event;
            if (! $service instanceof Service) {
                continue;
            }
            $services[$service->trueDate()->format('Ymd')][] = $service;
        }

        $corsOrigin = $request->input('corsOrigin', '');
        $report = $this->getKey();
        $url = route('report.embed', compact('report', 'corsOrigin', 'singleDay', 'singleService', 'noScript'));

        $randomId = uniqid();
        /** @var Response $response */
        $response = response()
            ->view(
                $this->getViewName('embed'),
                compact('randomId', 'services', 'url', 'cities', 'errors', 'success', 'singleService', 'noScript')
            );

        return $response;
    }
}
