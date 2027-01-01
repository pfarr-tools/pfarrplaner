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

namespace App\Observers;

use App\Calendar\Services\RecurrenceMaterializationService;
use App\Models\Calendar\Occurence;
use App\Models\Service;

/**
 * Hält materialisierte Terminwiederholungen eines Gottesdienstes aktuell.
 *
 * Die fachliche Expansion inklusive dauerhafter Ausnahmen und Ferien-/
 * Feiertagsregeln liegt im RecurrenceMaterializationService. Der Observer
 * synchronisiert nur nach fachlichen Änderungen innerhalb des Projektions-
 * horizonts; der Scheduler erweitert ihn fortlaufend.
 */
class EventRecurrenceObserver
{
    /**
     * Materialisiert die Vorkommen eines neu angelegten Gottesdienstes.
     */
    public function created(Service $service): void
    {
        app(RecurrenceMaterializationService::class)->sync($service);
    }

    /**
     * Materialisiert die Vorkommen eines geänderten Gottesdienstes.
     */
    public function updated(Service $service): void
    {
        app(RecurrenceMaterializationService::class)->sync($service);
    }

    /**
     * Entfernt materialisierte Vorkommen eines gelöschten Gottesdienstes.
     */
    public function deleted(Service $service): void
    {
        // Soft-Delete/Force-Delete räumen die Projektion über die Service-Hooks auf.
    }

    /**
     * Materialisiert die Vorkommen eines wiederhergestellten Gottesdienstes.
     */
    public function restored(Service $service): void
    {
        app(RecurrenceMaterializationService::class)->sync($service);
    }

    /**
     * Entfernt materialisierte Vorkommen endgültig gelöschter Gottesdienste.
     */
    public function forceDeleted(Service $service): void
    {
        Occurence::query()->where('service_id', $service->id)->delete();
    }
}
