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

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\App;

/**
 * Liefert Build- und Versionsinformationen der Anwendung.
 *
 * Die Daten stammen aus package.json, dem Dateidatum und der aktiven
 * Umgebung. Sie werden unter anderem in Handbüchern, Installationsausgaben
 * und Adminansichten angezeigt.
 */
class PackageService
{
    /**
     * Liefert allgemeine Informationen zur Anwendung.
     *
     * @return array<string, mixed> Paketdaten, Build-Datum und Version als Zeichenketten
     */
    public static function info(): array
    {
        /** @var array{version: string, ...} $packageInfo Paketmetadaten aus package.json. */
        $packageInfo = json_decode(file_get_contents(base_path('package.json')) ?: '', true);
        $package = [
            'info' => $packageInfo,
            'date' => (new Carbon((int) filemtime(base_path('package.json'))))->setTimeZone(
                'Europe/Berlin'
            ),
            'env' => App::environment(),
        ];
        $package['buildDateString'] = $package['date']->isoFormat('dddd, DD. MMMM YYYY HH:mm');
        $package['buildVersion'] = $package['info']['version'].'-'.$package['env'];
        $package['versionString'] = $package['buildVersion'].', '.$package['buildDateString'];

        return $package;
    }
}
