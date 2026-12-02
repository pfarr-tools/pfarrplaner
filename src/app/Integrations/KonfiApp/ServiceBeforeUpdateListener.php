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

use App\Events\ServiceBeforeUpdate;
use App\Models\Places\City;
use Carbon\Carbon;

/**
 * Bereitet Änderungen an einem Gottesdienst für die Übertragung an KonfiApp vor.
 *
 * Der Listener reagiert nur auf Aktualisierungen mit einem KonfiApp-Veranstaltungstyp und
 * übernimmt ein übermitteltes Datum bereits vor dem Aufruf der Integration in das Modell.
 */
class ServiceBeforeUpdateListener
{
    /**
     * Handle the ServiceBeforeUpdate event
     *
     * @return void
     */
    public function handle(ServiceBeforeUpdate $event)
    {
        if (! isset($event->data['konfiapp_event_type'])) {
            return;
        }
        $city = $event->service->city;
        if ($city === null || ! $this->isIntegrationActive($city)) {
            return;
        }
        if (isset($event->data['date'])) {
            $date = $event->data['date'];
            if ($date instanceof Carbon || is_string($date)) {
                $event->service->date = $date instanceof Carbon ? $date : Carbon::parse($date);
            }
        }

        $this->resolveIntegration($city)->handleServiceUpdate(
            $event->service,
            $event->data['konfiapp_event_type'] ?? ''
        );
    }

    /**
     * Prüft, ob für die Gemeinde eine KonfiApp-Integration konfiguriert ist.
     *
     * @param  City  $city  Gemeinde des Gottesdienstes.
     * @return bool Wahr, wenn die Integration aktiv ist.
     */
    protected function isIntegrationActive(City $city): bool
    {
        return KonfiAppIntegration::isActive($city);
    }

    /**
     * Liefert die für die Gemeinde konfigurierte KonfiApp-Integration.
     *
     * @param  City  $city  Gemeinde des Gottesdienstes.
     * @return KonfiAppIntegration Integration mit dem Zugang der Gemeinde.
     */
    protected function resolveIntegration(City $city): KonfiAppIntegration
    {
        return KonfiAppIntegration::get($city);
    }
}
