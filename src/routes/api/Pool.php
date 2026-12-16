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

use App\Http\Controllers\Api\FuneralAvailabilityController;
use App\Http\Controllers\Api\PoolController;

Route::get('pools/{pool}/poolmasters/{date}', [PoolController::class, 'poolmasters'])->name('pool.poolmasters');
Route::get('absences/{absence}/poolmasters/period', [PoolController::class, 'poolmastersForAbsencePeriod'])
    ->name('absences.poolmasters.period');
Route::get('pools/mastered/{user}/{date}', [PoolController::class, 'mastered'])->name('pools.mastered');
Route::get('funeral-availability/cities/{city}/pools', [FuneralAvailabilityController::class, 'pools'])
    ->name('funeral-availability.pools');
Route::get('funeral-availability/pools/{poolmaster}/cities/{city}/{date}', [FuneralAvailabilityController::class, 'members'])
    ->name('funeral-availability.members');
Route::get('funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/context', [FuneralAvailabilityController::class, 'pastorContext'])
    ->name('funeral-availability.pastor-context');
Route::get('funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/after-duty', [FuneralAvailabilityController::class, 'afterDuty'])
    ->name('funeral-availability.after-duty');
