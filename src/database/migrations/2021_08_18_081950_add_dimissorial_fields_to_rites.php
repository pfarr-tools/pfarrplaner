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
use Illuminate\Support\Facades\Schema;

/**
 * Ergänzt Taufen und Bestattungen um Angaben zu Dimissorialien.
 *
 * Erfasst werden die Notwendigkeit, der Aussteller sowie Anforderungs- und Eingangsdatum.
 */
class AddDimissorialFieldsToRites extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('baptisms', function (Blueprint $table) {
            $table->boolean('needs_dimissorial')->nullable()->default(false);
            $table->string('dimissorial_issuer')->nullable();
            $table->date('dimissorial_requested')->nullable();
            $table->date('dimissorial_received')->nullable();
        });
        Schema::table('funerals', function (Blueprint $table) {
            $table->boolean('needs_dimissorial')->nullable()->default(false);
            $table->string('dimissorial_issuer')->nullable();
            $table->date('dimissorial_requested')->nullable();
            $table->date('dimissorial_received')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('baptisms', function (Blueprint $table) {
            $table->dropColumn(['needs_dimissorial', 'dimissorial_issuer', 'dimissorial_requested', 'dimissorial_received']);
        });
        Schema::table('funerals', function (Blueprint $table) {
            $table->dropColumn(['needs_dimissorial', 'dimissorial_issuer', 'dimissorial_requested', 'dimissorial_received']);
        });
    }
}
