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

namespace App\Maintenance\Patches;

use GuzzleHttp\Psr7\Request;

/**
 * Basisklasse für einmalige Wartungspatches.
 *
 * Patches werden über die Admin-Route anhand ihres Klassennamens erzeugt und aufgerufen.
 * Unterklassen überschreiben `patch()`, um die eigentliche Datenbereinigung durchzuführen.
 */
abstract class AbstractPatch
{
    /**
     * Erzeugt einen Patch ohne eigene Initialisierung.
     *
     * Unterklassen können hier benötigte Abhängigkeiten vorbereiten.
     */
    public function __construct() {}

    /**
     * Führt den Wartungspatch aus.
     *
     * Die Basisklasse ist bewusst leer; konkrete Patches ändern hier Daten und können
     * über die Anfrage zusätzliche Parameter erhalten.
     *
     * @param  Request  $request  Anfrage, die den Patch ausgelöst hat.
     */
    public function patch(Request $request): void {}
}
