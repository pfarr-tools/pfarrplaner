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
 * Time: 14:19
 */

namespace App\CalendarLinks;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Services\CalendarFeedService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Class AbsencesCalendarLink
 */
class AbsencesCalendarLink extends AbstractCalendarLink
{
    /**
     * @var string
     */
    protected $title = 'Urlaubskalender';

    /**
     * @var string
     */
    protected $description = 'Kalender mit allen Urlaubseinträgen, die du sehen kannst';

    /**
     * @var string
     */
    protected $viewName = 'absences';

    /**
     * @return string
     */
    public function setupRoute()
    {
        return route('ical.setup', ['key' => $this->getKey()]);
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
     * Return the absences visible to the given user.
     *
     * @return Collection<int, CalendarEntry>
     */
    public function getEntries(Request $request, User $user): Collection
    {
        $query = new CalendarQuery(
            start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
            end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
            sourceTypes: ['absence'],
        );
        $viewableAbsenceUserIds = [];
        foreach ($user->getViewableAbsenceUsers() as $viewableUser) {
            $viewableId = $viewableUser->getKey();
            if (is_int($viewableId) || is_string($viewableId)) {
                $viewableAbsenceUserIds[] = $viewableId;
            }
        }
        $context = app(CalendarAccessService::class)
            ->forUser($user, $viewableAbsenceUserIds);

        return app(CalendarFeedService::class)->query($user, $query, $context);
    }

    /**
     * Liefert das Legacy-UID-Schema für Abwesenheiten.
     */
    public function uidScheme(): string
    {
        return 'absence';
    }
}
