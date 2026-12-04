<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

use App\Http\Controllers\CalendarConnectionController;

Route::get('/kalenderverbindung/neu', [CalendarConnectionController::class, 'create'])
    ->middleware('auth')
    ->name('calendarConnection.create');
Route::post('/kalenderverbindung', [CalendarConnectionController::class, 'store'])
    ->middleware('auth')
    ->name('calendarConnection.store');
Route::get('/kalenderverbindung/{calendarConnection}/bearbeiten', [CalendarConnectionController::class, 'edit'])
    ->middleware('auth')
    ->name('calendarConnection.edit');
Route::patch('/kalenderverbindung/{calendarConnection}', [CalendarConnectionController::class, 'update'])
    ->middleware('auth')
    ->name('calendarConnection.update');
Route::delete('/kalenderverbindung/{calendarConnection}', [CalendarConnectionController::class, 'destroy'])
    ->middleware('auth')
    ->name('calendarConnection.destroy');
