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

namespace App\Events;

use App\Models\People\User;
use App\Models\Service;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Event raised after a service has been updated.
 */
class ServiceUpdated implements ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var Service */
    public $service;

    /** @var Collection<int, User&object{pivot: Pivot&object{category: string}}> */
    public $originalParticipants;

    /** @var list<int> Users receiving a separate assignment email. */
    public readonly array $suppressedNotificationUserIds;

    /**
     * Create a new event instance.
     *
     * @param  Service  $service  Updated service.
     * @param  Collection<int, User&object{pivot: Pivot&object{category: string}}>  $originalParticipants  Participants before the change.
     * @param  list<int>  $suppressedNotificationUserIds  Users notified separately.
     */
    public function __construct(Service $service, Collection $originalParticipants, array $suppressedNotificationUserIds = [])
    {
        Log::debug('ServiceUpdated called on service #'.$service->id);
        $this->service = $service;
        $this->originalParticipants = $originalParticipants;
        $this->suppressedNotificationUserIds = $suppressedNotificationUserIds;

    }
}
