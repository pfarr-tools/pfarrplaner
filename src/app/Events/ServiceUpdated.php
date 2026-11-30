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

use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\People\User;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Event raised after a service has been updated.
 */
class ServiceUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /** @var Service */
    public $service;

    /** @var \Illuminate\Database\Eloquent\Collection<int, User&object{pivot: Pivot&object{category: string}}> */
    public $originalParticipants;

    /**
     * Create a new event instance.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, User&object{pivot: Pivot&object{category: string}}>  $originalParticipants  Participants before the change.
     */
    public function __construct(Service $service, Collection $originalParticipants)
    {
        Log::debug('ServiceUpdated called on service #'.$service->id);
        $this->service = $service;
        $this->originalParticipants = $originalParticipants;

        // update youtube if necessary
        if (($service->youtube_url ?? '') !== '' && ($service->city->google_access_token ?? '') !== ''
            && YoutubeIntegration::isConfigured()) {
            $this->updateBroadcastIfAvailable(Broadcast::get($service));
        }

    }

    /**
     * Update a YouTube broadcast when the service still has a matching broadcast.
     *
     * @param  Broadcast|null  $broadcast  Broadcast found for the updated service.
     */
    private function updateBroadcastIfAvailable(?Broadcast $broadcast): void
    {
        $broadcast?->update();
    }
}
