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

namespace App\Services;

use App\Helpers\YoutubeHelper;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Carbon\Carbon;
use Google_Service_YouTube_LiveBroadcastSnippet;
use Google_Service_YouTube_VideoSnippet;
use LogicException;

/**
 * Kapselt YouTube-/Streaming-Metadaten eines Gottesdienstes außerhalb des Modells.
 */
class ServiceBroadcastService
{
    /**
     * Liefert das Datum des Gottesdienstes oder wirft bei fehlendem Datum.
     */
    private function serviceDate(Service $service): Carbon
    {
        $date = $service->date;
        if (! $date instanceof Carbon) {
            throw new LogicException('Der Gottesdienst hat kein Datum.');
        }

        return $date;
    }

    /**
     * Liefert den Sendetitel inklusive liturgischem Fallback.
     */
    public function title(Service $service): string
    {
        $liturgy = LiturgyService::getLiturgyInfoByDate($this->serviceDate($service)->format('Y-m-d'));

        return (string) ($service->title ?: (is_array($liturgy) && isset($liturgy['Bezeichnung'])
            ? $this->stringify($liturgy['Bezeichnung']).' ('.$this->serviceDate($service)->format('d.m.Y').')'
            : 'Gottesdienst mit '.$service->participantsText('P', true)));
    }

    /**
     * Rendert die öffentliche Videobeschreibung.
     */
    public function description(Service $service): string
    {
        return view(
            'services.youtube.snippet.description',
            [
                'service' => $service,
                'liturgy' => LiturgyService::getLiturgyInfoByDate($this->serviceDate($service)->format('Y-m-d')),
            ],
        )->render();
    }

    /**
     * Liefert den geplanten Sendebeginn in UTC.
     */
    public function startTime(Service $service): Carbon
    {
        return $this->serviceDate($service)->copy()->setTimezone('UTC');
    }

    /**
     * Formatiert den geplanten Sendebeginn für die YouTube-API.
     */
    public function videoTimeString(Service $service): string
    {
        return $this->startTime($service)->format('Y-m-d\TH:i:s').'.000Z';
    }

    /**
     * Erzeugt die YouTube-Live-Broadcast-Metadaten.
     */
    public function broadcastSnippet(Service $service): Google_Service_YouTube_LiveBroadcastSnippet
    {
        $snippet = new Google_Service_YouTube_LiveBroadcastSnippet;
        $snippet->setTitle($this->stringify($this->title($service)));
        $snippet->setDescription($this->description($service));
        $snippet->setScheduledStartTime($this->videoTimeString($service));

        return $snippet;
    }

    /**
     * Erzeugt die YouTube-Videometadaten.
     */
    public function videoSnippet(Service $service): Google_Service_YouTube_VideoSnippet
    {
        $snippet = new Google_Service_YouTube_VideoSnippet;
        $snippet->setTitle($this->stringify($this->title($service)));
        $snippet->setDescription($this->description($service));
        $snippet->setCategoryId('24');

        return $snippet;
    }

    /**
     * Ermittelt die Live-Dashboard-URL für Gemeinde und Stream.
     */
    public function liveDashboardUrl(Service $service): string
    {
        if ($service->city === null) {
            return '';
        }

        return ((string) $service->city->youtube_channel_url !== '')
            ? YoutubeHelper::getLiveDashboardUrl($service->city, (string) $service->youtube_url)
            : '';
    }

    /**
     * Wandelt skalare oder stringfähige Werte sicher in Text um.
     */
    private function stringify(mixed $value): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if ($value instanceof \Stringable) {
            return $value->__toString();
        }

        return '';
    }

    /**
     * Liefert die aktive Broadcast-Projektion, sofern vorhanden.
     */
    public function broadcastFor(Service $service): ?Broadcast
    {
        return Broadcast::get($service);
    }
}
