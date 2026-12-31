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

use App\Http\Controllers\Api\RecurrenceController;
use App\Http\Controllers\Api\RecurrenceExceptionController;
use App\Http\Controllers\Api\ServiceController;

Route::get('servicesByDayAndCity/{day}/{city}', [ServiceController::class, 'byDayAndCity'])->name('services.byDayAndCity');
Route::get('user/{user}/services', [ServiceController::class, 'byUser'])->name('user.services');

// authenticated:
Route::get('service/{service}', [ServiceController::class, 'show'])->middleware('auth:sanctum,api')->name('service.show');
Route::patch('service/{service}', [ServiceController::class, 'update'])->middleware('auth:sanctum,api')->name('service.update');
Route::delete('service/{service:slug}', [ServiceController::class, 'destroy'])->middleware('auth:sanctum,api')->name('service.destroy');

Route::post('/service/{service}/assign', [ServiceController::class, 'assign'])->middleware('auth:sanctum,api')->name('service.assign');
Route::post('/service/{service}/claim-predicant', [ServiceController::class, 'claimPredicant'])->middleware('auth:sanctum,api')->name('service.claimPredicant');
Route::post('/service/{service}/recurrence-preview', [RecurrenceController::class, 'preview'])->middleware('auth:sanctum,api')->name('service.recurrence.preview');
Route::get('/service/{service}/recurrence-exceptions', [RecurrenceExceptionController::class, 'index'])->middleware('auth:sanctum,api')->name('service.recurrence-exceptions.index');
Route::post('/service/{service}/recurrence-exceptions', [RecurrenceExceptionController::class, 'store'])->middleware('auth:sanctum,api')->name('service.recurrence-exceptions.store');
Route::delete('/service/{service}/recurrence-exceptions/{exception}', [RecurrenceExceptionController::class, 'destroy'])->middleware('auth:sanctum,api')->name('service.recurrence-exceptions.destroy');

Route::get('gottesdienste/{date}/{cities}', [ServiceController::class, 'byMonth'])->middleware('auth:sanctum,api')->name('services.calendar.month');
