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
 * Time: 13:42
 */

namespace App\CalendarLinks;

use App\Calendar\Data\CalendarQuery;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Class PersonalServicesCalendarLink
 */
class PersonalServicesCalendarLink extends AbstractCalendarLink
{
    /**
     * @var string
     */
    protected $title = 'Eigene Gottesdienste';

    /**
     * @var string
     */
    protected $description = 'Kalender, der nur deine eigenen Gottesdienste enthält';

    /**
     * @return string
     */
    public function setupRoute()
    {
        return route('ical.setup', ['key' => $this->getKey(), 'includeHidden' => request()->input('includeHidden', 0)]);
    }

    /**
     * @param  Request  $request  Incoming request.
     * @return void
     */
    public function setDataFromRequest(Request $request)
    {
        if (Auth::user() !== null) {
            $this->data['user'] = Auth::user()->id;
        }
    }

    /**
     * Return the services the given user participates in.
     *
     * @return Collection<int, CalendarEntry>
     */
    public function getEntries(Request $request, User $user): Collection
    {
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['service'],
            userIds: [$user->id],
        );
        $entries = app(CalendarFeedService::class)->query($user, $query);

        return $entries->filter(
            static fn (CalendarEntry $entry): bool => ($entry->metadata['event_class'] ?? 'service') === 'service',
        )->values();
    }
}
