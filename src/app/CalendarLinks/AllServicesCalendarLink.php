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
 * Date: 29.10.2019
 * Time: 13:45
 */

namespace App\CalendarLinks;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Class AllServicesCalendarLink
 */
class AllServicesCalendarLink extends AbstractCalendarLink
{
    /**
     * @var string
     */
    protected $title = 'Gottesdienste nach Kirchengemeinden';

    /**
     * @var string
     */
    protected $description = 'Kalender, der alle Gottesdienste ausgewählter Kirchengemeinden enthält';

    protected $needs = ['cities', 'includeHidden'];

    /**
     * Prepare the setup data for the all-services calendar.
     *
     * @return array<string, mixed> Cities available to the authenticated user.
     */
    public function setupData()
    {
        $user = Auth::user();
        $cities = $user === null ? [] : $user->cities;

        return compact('cities');
    }

    /**
     * @param  Request  $request  Incoming request.
     * @return void
     */
    public function setDataFromRequest(Request $request)
    {
        $cities = $request->input('cities', $request->input('includeCities', []));
        if (is_string($cities)) {
            $cityItems = explode(str_contains($cities, ',') ? ',' : '-', $cities);
        } elseif (is_array($cities)) {
            $cityItems = $cities;
        } else {
            $cityItems = [];
        }
        $normalized = array_values(array_filter(array_map(
            static fn (mixed $city): string => is_scalar($city) ? trim((string) $city) : '',
            $cityItems,
        ), static fn (string $city): bool => $city !== ''));
        $this->data['cities'] = implode(',', $normalized);
    }

    /**
     * @return Collection<int, CalendarEntry>
     */
    public function getEntries(Request $request, User $user): Collection
    {
        $cities = $this->data['cities'] ?? $request->input('cities', '');
        $cityItems = is_string($cities) ? explode(',', $cities) : (is_array($cities) ? $cities : []);
        $cityIds = [];
        foreach ($cityItems as $city) {
            if (is_scalar($city) && trim((string) $city) !== '') {
                $cityIds[] = (string) $city;
            }
        }
        $includeHidden = (bool) $request->input('includeHidden', 0);
        $query = new CalendarQuery(
            start: CarbonImmutable::now('Europe/Berlin')->subYears(1)->startOfYear()->utc(),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            cityIds: $cityIds,
            visibilities: $includeHidden ? null : [CalendarEntryVisibility::PUBLIC],
            includeRecurring: true,
        );
        $entries = app(CalendarFeedService::class)->query($user, $query);

        return $entries->filter(
            static fn (CalendarEntry $entry): bool => ($entry->metadata['event_class'] ?? 'service') === 'service',
        )->values();
    }
}
