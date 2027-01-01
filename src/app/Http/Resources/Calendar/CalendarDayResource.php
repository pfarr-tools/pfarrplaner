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

namespace App\Http\Resources\Calendar;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use App\Services\LiturgyService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

/**
 * Ressource für einen einzelnen Kalendertag.
 *
 * Fasst liturgische Informationen, für den angemeldeten Nutzer sichtbare
 * Abwesenheiten und die Gottesdienste des Tages zusammen. Die Termine und
 * Abwesenheiten werden über die zentrale Kalenderabfrage autorisiert; ohne
 * angemeldeten Nutzer bleibt die Abwesenheitsliste leer.
 */
class CalendarDayResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var string $dateValue */
        $dateValue = $this->resource;
        $date = Carbon::parse($dateValue);
        /** @var array<int, array{Bezeichnung: string, 'CSS-Farbe': string, Festkreis: string, Predigt: string}> $liturgy */
        $liturgy = LiturgyService::getLiturgyInfoByDate($date);

        $actor = Auth::user();
        $access = app(CalendarAccessService::class);
        $eventQuery = app(CalendarEventQueryService::class);
        $start = CarbonImmutable::instance($date->copy()->startOfDay())->utc();
        $end = CarbonImmutable::instance($date->copy()->endOfDay())->utc()->addSecond();
        $context = $actor instanceof User
            ? $access->forUser($actor, $this->viewableAbsenceUserIds($actor))
            : CalendarAccessContext::guest();
        $services = $eventQuery->services(
            new CalendarQuery(
                start: $start,
                end: $end,
                sourceTypes: ['service'],
                visibilities: $actor instanceof User ? null : [CalendarEntryVisibility::PUBLIC],
            ),
            $context,
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );
        $absences = $actor instanceof User
            ? $eventQuery->absences(
                new CalendarQuery(
                    start: $start,
                    end: $end,
                    sourceTypes: ['absence'],
                ),
                $context,
            )->filter(
                static function (Absence $absence): bool {
                    $owner = $absence->user;

                    return $owner instanceof User && (bool) $owner->show_vacations_with_services;
                },
            )->values()
            : new Collection;

        return [
            'date' => $this->resource,
            'liturgy' => isset($liturgy[0]) ? [
                'title' => $liturgy[0]['Bezeichnung'],
                'litColor' => $liturgy[0]['CSS-Farbe'],
                'feastCircleName' => $liturgy[0]['Festkreis'],
                'perikope' => $liturgy[0]['Predigt'],
            ] : [],
            'absences' => CalendarAbsenceResource::collection($absences),
            'services' => new CalendarServiceIdCollectionResource($services),
        ];
    }

    /**
     * Sammelt die für den Akteur lesbaren Abwesenheitskonten.
     *
     * @return list<int|string>
     */
    private function viewableAbsenceUserIds(User $actor): array
    {
        $ids = [];
        foreach ($actor->getViewableAbsenceUsers() as $user) {
            $id = $user->getKey();
            if (is_int($id) || is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
