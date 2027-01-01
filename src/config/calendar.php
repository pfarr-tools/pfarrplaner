<?php

use App\Calendar\Projectors\AbsenceProjector;
use App\Calendar\Projectors\BaptismProjector;
use App\Calendar\Projectors\FuneralProjector;
use App\Calendar\Projectors\ServiceProjector;
use App\Calendar\Projectors\WeddingProjector;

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

return [
    'vacation_state' => env('VACATION_STATE', 'BW'),
    'vacation_url' => env('VACATION_URL'),
    'auto_project' => env('CALENDAR_AUTO_PROJECT', true),
    'recurrence_horizon_months' => env('CALENDAR_RECURRENCE_HORIZON_MONTHS', 60),
    'recurrence_past_months' => env('CALENDAR_RECURRENCE_PAST_MONTHS', 24),
    'recurrence_max_occurrences' => env('CALENDAR_RECURRENCE_MAX_OCCURRENCES', 5000),
    'projectors' => [
        ServiceProjector::class,
        AbsenceProjector::class,
        BaptismProjector::class,
        FuneralProjector::class,
        WeddingProjector::class,
    ],
];
