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

namespace App\Integrations\MailNotifications;

use App\Events\ServiceUpdated;
use App\Models\Subscription;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Versendet Benachrichtigungen über geänderte Gottesdienste an Abonnenten.
 *
 * Entfernte Mitwirkende werden besonders berücksichtigt, damit auch sie die Änderung
 * erhalten. Vergangene Gottesdienste lösen keinen Versand aus.
 */
class ServiceUpdatedListener
{
    /**
     * Löst den Versand der Änderungsbenachrichtigung aus.
     *
     * @param  ServiceUpdated  $event  Ereignis mit dem geänderten Gottesdienst und den ursprünglichen Beteiligten.
     */
    public function handle(ServiceUpdated $event): void
    {
        // don't send notifications for past services
        $serviceDate = $event->service->date;
        if ($serviceDate === null || $serviceDate < Carbon::now()) {
            return;
        }

        // find participants who have been removed:
        $removed = new Collection;
        foreach ($event->originalParticipants as $participant) {
            if (! $event->service->participants->contains($participant)) {
                $removed->push($participant);
            }
        }
        Subscription::send($event->service, \App\Mail\ServiceUpdated::class, [], $removed, false, $event->suppressedNotificationUserIds);

    }
}
