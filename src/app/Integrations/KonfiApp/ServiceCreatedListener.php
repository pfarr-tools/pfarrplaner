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

namespace App\Integrations\KonfiApp;

use App\Events\ServiceCreated;

/**
 * Reagiert auf neu angelegte Gottesdienste und überträgt sie an KonfiApp.
 *
 * Die Übertragung erfolgt nur für Gemeinden mit aktiver Integration und nur wenn am
 * Gottesdienst ein KonfiApp-Veranstaltungstyp hinterlegt ist.
 */
class ServiceCreatedListener
{
    /**
     * Übermittelt einen neu angelegten Gottesdienst an die KonfiApp der Gemeinde.
     *
     * @param  ServiceCreated  $event  Ereignis mit dem neu angelegten Gottesdienst.
     */
    public function handle(ServiceCreated $event): void
    {
        $city = $event->service->city;
        if ($city !== null && KonfiAppIntegration::isActive($city)) {
            KonfiAppIntegration::get($city)->handleServiceUpdate($event->service, $event->service->konfiapp_event_type);
        }
    }
}
