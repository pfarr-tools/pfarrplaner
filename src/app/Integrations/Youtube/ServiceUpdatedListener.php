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
 */

namespace App\Integrations\Youtube;

use App\Events\ServiceUpdated;
use App\Models\Streaming\Broadcast;

/**
 * Aktualisiert die YouTube-Übertragung nach einer Gottesdienständerung.
 */
class ServiceUpdatedListener
{
    /**
     * Behandelt die Änderung eines Gottesdienstes.
     *
     * @param  ServiceUpdated  $event  Ereignis mit dem geänderten Gottesdienst.
     */
    public function handle(ServiceUpdated $event): void
    {
        $service = $event->service;

        if (($service->youtube_url ?? '') === ''
            || ($service->city->google_access_token ?? '') === ''
            || ! YoutubeIntegration::isConfigured()) {
            return;
        }

        $this->updateBroadcastIfAvailable(Broadcast::get($service));
    }

    /**
     * Aktualisiert eine vorhandene Übertragung.
     *
     * @param  Broadcast|null  $broadcast  Gefundene Übertragung.
     */
    protected function updateBroadcastIfAvailable(?Broadcast $broadcast): void
    {
        $broadcast?->update();
    }
}
