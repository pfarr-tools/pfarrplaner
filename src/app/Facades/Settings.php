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

namespace App\Facades;

use App\Services\SettingsService;
use Illuminate\Support\Facades\Facade;

/**
 * Fassade für den zentralen Einstellungsdienst.
 *
 * Leitet statische Aufrufe wie `Settings::get(...)` an den im Container registrierten
 * SettingsService weiter und bietet damit einen einheitlichen Zugriff auf Anwendungseinstellungen.
 */
class Settings extends Facade
{
    /**
     * Liefert den Container-Schlüssel des hinter der Fassade liegenden Dienstes.
     *
     * @return class-string<SettingsService> Klasse des Einstellungsdienstes.
     */
    protected static function getFacadeAccessor()
    {
        return SettingsService::class;
    }
}
