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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('services', function (Blueprint $table) {
            $table->datetime('date')->nullable();
            $table->unsignedInteger('day_id')->nullable()->change();
        });

        if (! Schema::hasTable('days')) {
            return;
        }
        $dayDates = [];
        foreach (DB::table('days')->get(['id', 'date']) as $dayRow) {
            $dayId = $dayRow->id ?? null;
            $dayDate = $dayRow->date ?? null;
            if ((is_int($dayId) || is_string($dayId)) && is_string($dayDate) && $dayDate !== '') {
                $dayDates[(string) $dayId] = $dayDate;
            }
        }
        foreach (DB::table('services')->get(['id', 'day_id', 'time']) as $serviceRow) {
            $serviceId = $serviceRow->id ?? null;
            if (! is_int($serviceId) && ! is_string($serviceId)) {
                continue;
            }
            $dayId = $serviceRow->day_id ?? null;
            $storedDay = (is_int($dayId) || is_string($dayId)) ? ($dayDates[(string) $dayId] ?? null) : null;
            $dateString = is_string($storedDay) ? $storedDay : date('Y-m-d');
            $time = $serviceRow->time ?? null;
            if (is_string($time) && trim($time) !== '') {
                $dateString .= ' '.trim($time);
            }
            $date = Carbon\Carbon::parse($dateString, 'Europe/Berlin')->setTimezone('UTC')->setSeconds(0);
            DB::table('services')->where('id', $serviceId)->update(['date' => $date]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('date');
        });
    }
};
