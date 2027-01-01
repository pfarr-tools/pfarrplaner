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
use App\Models\Places\City;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Class CityEventsCalendarLink
 */
class CityEventsCalendarLink extends AbstractCalendarLink
{
    /**
     * @var string
     */
    protected $title = 'Kombinierter Veranstaltungskalender';

    /**
     * @var string
     */
    protected $description = 'Kalender, neben den Gottesdiensten auch die Veranstaltungen (aus Outlook, Online Planer) einer Kirchengemeinde enthält.';

    /**
     * @var string
     */
    protected $viewName = 'occurences';

    /** @var string[] */
    protected $needs = ['cities', 'includeHidden'];

    /**
     * Prepare the setup data for the combined city events calendar.
     *
     * @return array<string, mixed> Cities available to the authenticated user.
     */
    public function setupData(): array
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
        if ($request->has('cities')) {
            $cities = $request->input('cities');
            $this->data['cities'] = explode(',', is_string($cities) ? $cities : '');
        } elseif ($request->has('city')) {
            $this->data['cities'] = [$request->input('city')];
        } else {
            abort(404);
        }
    }

    /**
     * Liefert die im Kalender darzustellenden Veranstaltungen.
     *
     * @return Collection<int, CalendarEntry> Veranstaltungen im Zeitraum.
     */
    public function getEntries(Request $request, User $user): Collection
    {
        $hidden = (bool) $request->input('includeHidden', false);
        $cities = $this->data['cities'] ?? [];
        $cityIds = [];
        foreach (is_array($cities) ? $cities : [$cities] as $city) {
            if (is_int($city) || is_string($city)) {
                $cityIds[] = $city;
            }
        }
        $query = new CalendarQuery(
            start: CarbonImmutable::now('Europe/Berlin')->subYear()->utc(),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            cityIds: $cityIds,
            visibilities: $hidden ? null : [CalendarEntryVisibility::PUBLIC],
            includeRecurring: true,
        );

        return app(CalendarFeedService::class)->query($user, $query);
    }

    /**
     * Set the cities whose events are included in the calendar.
     *
     * @param  array<int, int|string>  $cities  City identifiers to include.
     */
    public function setCities(array $cities): void
    {
        $this->data['cities'] = $cities;
    }

    /**
     * @return string
     */
    public function filename()
    {
        return 'veranstaltungen-'.City::whereIn('id', $this->data['cities'] ?? [])->pluck('name')->map(function (mixed $item) {
            return Str::replace('/', '_', Str::slug(is_string($item) ? $item : ''));
        })->implode('-').'.ics';
    }
}
