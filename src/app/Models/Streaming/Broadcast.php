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

namespace App\Models\Streaming;

use App\Helpers\YoutubeHelper;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Google\Service\Exception;
use Google\Service\YouTube\LiveBroadcast;
use Google\Service\YouTube\LiveBroadcastListResponse;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Google\Service\YouTube\Resource\Videos;
use Google_Client;
use Google_Exception;
use Google_Service_YouTube;
use Google_Service_YouTube_LiveBroadcast;
use Google_Service_YouTube_LiveBroadcastStatus;
use Google_Service_YouTube_Video;
use Illuminate\Support\Facades\Log;

/**
 * Class Broadcast
 */
class Broadcast
{
    /** @var Service */
    protected $service = null;

    /** @var City|null */
    protected $city = null;

    /** @var Google_Client */
    protected $client = null;

    /** @var Google_Service_YouTube */
    protected $youtube = null;

    /** @var Google_Service_YouTube_LiveBroadcast */
    protected $liveBroadcast = null;

    /**
     * Initialize the YouTube API client, optionally for a given service.
     *
     * @param  Service|null  $service  Service whose YouTube broadcast should be managed.
     *
     * @throws Google_Exception
     */
    public function __construct(?Service $service = null)
    {
        if (YoutubeIntegration::isConfigured()) {
            if ($service !== null) {
                $this->setService($service);
            }

            $client = new Google_Client;
            /** @var array<string, mixed>|string $googleConfig */
            $googleConfig = config('google');
            $client->setAuthConfig($googleConfig);
            $client->addScope(Google_Service_YouTube::YOUTUBE);
            $this->setClient($client);

            $youtube = new Google_Service_YouTube($client);
            $this->setYoutube($youtube);
        }
    }

    /**
     * Load a YouTube broadcast and its linked service by the YouTube broadcast ID.
     *
     * @param  string  $id  YouTube broadcast ID.
     * @param  City  $city  City whose YouTube credentials should be used.
     * @return Broadcast|null
     *
     * @throws Google_Exception
     */
    public static function getFromId($id, $city)
    {
        if (! YoutubeIntegration::isConfigured()) {
            return null;
        }

        $instance = new Broadcast;
        $instance->authenticate($city);
        /** @var LiveBroadcastListResponse $broadcastsResponse */
        $broadcastsResponse = $instance->liveBroadcasts()->listLiveBroadcasts(
            'id,snippet,contentDetails,status',
            ['id' => $id]
        );
        /** @var LiveBroadcast|null $broadcast */
        $broadcast = $broadcastsResponse->getItems()[0] ?? null;
        if ($broadcast !== null) {
            $instance->setLiveBroadcast($broadcast);
            $service = Service::where('youtube_url', 'https://youtu.be/'.$id)->first();
            if ($service !== null) {
                $instance->setService($service);
            }
        }

        return $broadcast !== null ? $instance : null;
    }

    /**
     * @return Broadcast|null
     */
    public static function get(Service $service)
    {
        if (! YoutubeIntegration::isConfigured()) {
            return null;
        }

        $instance = new Broadcast($service);
        $city = $service->city;
        if ($city === null) {
            return null;
        }
        try {
            $instance->authenticate($city);
        } catch (\Exception $exception) {
            Log::warning(
                'YouTube broadcast lookup skipped for city ID '.($service->city_id ?? 'unknown')
                .' after authentication failure ('.$exception::class.').'
            );

            return null;
        }
        /** @var LiveBroadcastListResponse $broadcastsResponse */
        $broadcastsResponse = $instance->liveBroadcasts()->listLiveBroadcasts(
            'id,snippet,contentDetails,status',
            ['id' => YoutubeHelper::getCode($service->youtube_url ?? '')]
        );

        /** @var LiveBroadcast|null $broadcast */
        $broadcast = $broadcastsResponse->getItems()[0] ?? null;
        if ($broadcast !== null) {
            $instance->setLiveBroadcast($broadcast);
        }

        return $broadcast !== null ? $instance : null;
    }

    /**
     * Authenticate the broadcast client with a city's Google credentials.
     *
     * @param  City  $city  City whose credentials should be used.
     */
    public function authenticate(City $city): void
    {
        if ($this->getCity() !== $city) {
            $this->setCity($city);
        }
        YoutubeIntegration::refreshAccessToken($this->client, $city);
    }

    /**
     * Return the YouTube API service used by this broadcast.
     */
    public function getYoutube(): Google_Service_YouTube
    {
        return $this->youtube;
    }

    /**
     * Replace the YouTube API service used by this broadcast.
     *
     * @param  Google_Service_YouTube  $youtube  API service instance.
     */
    public function setYoutube(Google_Service_YouTube $youtube): void
    {
        $this->youtube = $youtube;
    }

    /**
     * Return the typed liveBroadcasts resource of the configured YouTube service.
     */
    private function liveBroadcasts(): LiveBroadcasts
    {
        /** @var LiveBroadcasts $liveBroadcasts */
        $liveBroadcasts = $this->getYoutube()->liveBroadcasts;

        return $liveBroadcasts;
    }

    /**
     * Return the typed videos resource of the configured YouTube service.
     */
    private function videos(): Videos
    {
        /** @var Videos $videos */
        $videos = $this->getYoutube()->videos;

        return $videos;
    }

    /**
     * Update video metadata and remove a partially created broadcast if that update fails.
     *
     * @param  Google_Service_YouTube_Video  $video  Video metadata to apply.
     * @param  string  $broadcastId  ID of the broadcast created before this update.
     */
    protected function updateBroadcastVideo(Google_Service_YouTube_Video $video, string $broadcastId): void
    {
        try {
            $this->videos()->update('snippet,status', $video);
        } catch (\Throwable $exception) {
            try {
                $this->liveBroadcasts()->delete($broadcastId);
            } catch (\Throwable $cleanupException) {
                Log::warning(
                    'YouTube broadcast cleanup failed after video metadata update error ('
                    .$cleanupException::class.').'
                );
            }

            throw $exception;
        }
    }

    /**
     * Determine a valid future start time for a newly inserted broadcast.
     *
     * YouTube rejects insert requests whose scheduled start time is not in the
     * future. Services that have already started are therefore scheduled just
     * ahead of the current time instead of forwarding the stale service start.
     *
     * @param  Service  $service  Service the broadcast is created for.
     * @return string UTC timestamp formatted for the YouTube Data API.
     */
    protected function scheduledStartTimeForCreate(Service $service): string
    {
        $scheduledStart = $service->getBroadcastStartTime();
        $minimumStart = Carbon::now('UTC')->addMinute();
        if ($scheduledStart->lessThan($minimumStart)) {
            $scheduledStart = $minimumStart;
        }

        return $scheduledStart->format('Y-m-d\TH:i:s').'.000Z';
    }

    /**
     * @param  string  $statusString
     * @return Broadcast
     */
    public static function create(Service $service, $statusString = 'public')
    {
        if (! YoutubeIntegration::isConfigured()) {
            throw new \RuntimeException('Die Google-YouTube-Integration ist nicht konfiguriert.');
        }

        $instance = new Broadcast($service);

        $city = $service->city;
        if ($city === null) {
            throw new \RuntimeException('Dem Gottesdienst ist keine Kirchengemeinde zugeordnet.');
        }

        $instance->authenticate($city);

        // Create an object for the liveBroadcast resource's status, and set the
        // broadcast's status to "private".
        $status = new Google_Service_YouTube_LiveBroadcastStatus;
        if (! in_array($statusString, ['private', 'public', 'unlisted'], true)) {
            $statusString = 'public';
        }
        $status->setPrivacyStatus($statusString);
        $status->setSelfDeclaredMadeForKids(false);

        $contentDetails = new \Google_Service_YouTube_LiveBroadcastContentDetails;
        $boundStreamId = $city->youtube_passive_stream_id ?? '';
        if ($boundStreamId !== '') {
            $contentDetails->setBoundStreamId($boundStreamId);
        }

        // Create the API request that inserts the liveBroadcast resource.
        $broadcastSnippet = $service->getBroadcastSnippet();
        $broadcastSnippet->setScheduledStartTime($instance->scheduledStartTimeForCreate($service));
        $broadcastInsert = new Google_Service_YouTube_LiveBroadcast;
        $broadcastInsert->setSnippet($broadcastSnippet);
        $broadcastInsert->setStatus($status);
        $broadcastInsert->setContentDetails($contentDetails);
        $broadcastInsert->setKind('youtube#liveBroadcast');

        // Execute the request and return an object that contains information
        // about the new broadcast.
        /** @var LiveBroadcast $broadcastsResponse */
        $broadcastsResponse = $instance->liveBroadcasts()->insert(
            'snippet,status,contentDetails',
            $broadcastInsert,
            []
        );
        $instance->setLiveBroadcast($broadcastsResponse);

        $video = new Google_Service_YouTube_Video;
        $video->setId($broadcastsResponse->id);
        $video->setSnippet($service->getVideoSnippet());
        $videoStatus = new \Google_Service_YouTube_VideoStatus;
        $videoStatus->setSelfDeclaredMadeForKids($city->youtube_self_declared_for_children === 1);
        $video->setStatus($videoStatus);

        $instance->updateBroadcastVideo($video, (string) $broadcastsResponse->id);

        return $instance;
    }

    /**
     * Delete the YouTube broadcast associated with a service.
     *
     * @param  Service  $service  Service whose broadcast should be deleted.
     */
    public static function delete(Service $service): void
    {
        if ($service->city === null) {
            return;
        }
        $youtube = YoutubeIntegration::get($service->city)->getYoutube();
        /** @var LiveBroadcasts $liveBroadcasts */
        $liveBroadcasts = $youtube->liveBroadcasts;
        /** @var string $broadcastId */
        $broadcastId = YoutubeHelper::getCode($service->youtube_url ?? '');
        $liveBroadcasts->delete($broadcastId);
        $service->update(['youtube_url' => '']);
    }

    /**
     * Update the remote broadcast description from the current service data.
     */
    public function update(): void
    {
        $broadcast = $this->getLiveBroadcast();
        $broadcast->setSnippet($this->service->getBroadcastSnippet());
        $this->liveBroadcasts()->update('id,snippet,contentDetails,status', $broadcast);
    }

    /**
     * Return the public URL of the current broadcast.
     *
     * @return string
     */
    public function getSharerUrl()
    {
        return is_object($this->liveBroadcast) ? 'https://youtu.be/'.$this->liveBroadcast->getId() : '';
    }

    /**
     * Return the YouTube Studio URL of the current broadcast.
     *
     * @return string
     */
    public function getLiveDashboardUrl()
    {
        return is_object($this->liveBroadcast) ? 'https://studio.youtube.com/video/'
            .$this->liveBroadcast->getId()
            .'/livestreaming' : '';
    }

    /**
     * Return the local service associated with the broadcast.
     */
    public function getService(): Service
    {
        return $this->service;
    }

    /**
     * Associate the broadcast with a local service.
     *
     * @param  Service  $service  Local service represented by the broadcast.
     */
    public function setService(Service $service): void
    {
        $this->service = $service;
    }

    /**
     * Return the Google API client.
     */
    public function getClient(): Google_Client
    {
        return $this->client;
    }

    /**
     * Replace the Google API client.
     *
     * @param  Google_Client  $client  Configured Google API client.
     */
    public function setClient(Google_Client $client): void
    {
        $this->client = $client;
    }

    /**
     * Return the loaded remote broadcast.
     */
    public function getLiveBroadcast(): Google_Service_YouTube_LiveBroadcast
    {
        return $this->liveBroadcast;
    }

    /**
     * Store the loaded remote broadcast.
     *
     * @param  Google_Service_YouTube_LiveBroadcast  $liveBroadcast  Remote broadcast.
     */
    public function setLiveBroadcast(Google_Service_YouTube_LiveBroadcast $liveBroadcast): void
    {
        $this->liveBroadcast = $liveBroadcast;
    }

    /**
     * List broadcasts owned by a city's YouTube channel.
     *
     * Authentication and API failures are logged and treated as an empty
     * result so pages such as the streaming troubleshooter stay reachable when
     * a city's stored YouTube credentials are missing or invalid.
     *
     * @param  City  $city  City whose YouTube broadcasts should be queried.
     * @param  string  $part  Comma-separated list of resource parts to include.
     * @return list<Google_Service_YouTube_LiveBroadcast> Broadcasts owned by the channel, or an empty list on failure.
     */
    private static function listOwnBroadcasts(City $city, string $part): array
    {
        try {
            $instance = new Broadcast;
            $instance->authenticate($city);

            /** @var LiveBroadcastListResponse $broadcastsResponse */
            $broadcastsResponse = $instance->liveBroadcasts()->listLiveBroadcasts(
                $part,
                ['mine' => true, 'maxResults' => 255]
            );

            /** @var list<Google_Service_YouTube_LiveBroadcast> $items */
            $items = $broadcastsResponse->getItems();

            return $items;
        } catch (\Throwable $exception) {
            Log::warning(
                'YouTube broadcast lookup skipped for city ID '.($city->id ?? 'unknown')
                .' after authentication or API failure ('.$exception::class.').'
            );

            return [];
        }
    }

    /**
     * Get the currently active broadcasts for a city.
     *
     * @param  City  $city  City whose YouTube broadcasts should be queried.
     * @return list<Google_Service_YouTube_LiveBroadcast> Broadcasts bound to the active stream.
     */
    public static function getActive(City $city): array
    {
        $activeStreamId = $city->youtube_active_stream_id ?? '';
        if ($activeStreamId === '' || ! YoutubeIntegration::isConfigured()) {
            return [];
        }
        $broadcasts = [];

        foreach (self::listOwnBroadcasts($city, 'id,snippet,status,contentDetails') as $broadcastItem) {
            /** @var LiveBroadcast $broadcastItem */
            if ($broadcastItem->getContentDetails()->boundStreamId === $activeStreamId
                && $broadcastItem->getStatus()->getLifeCycleStatus() !== 'complete') {
                // Das Google-Modell kennt keine deklarierte service-Eigenschaft.
                /** @var string $serviceProperty */
                $serviceProperty = 'service';
                $broadcastItem->{$serviceProperty} = Service::where('youtube_url', 'https://youtu.be/'.$broadcastItem->getId())->first();
                $broadcasts[] = $broadcastItem;

            }
        }

        return $broadcasts;
    }

    /**
     * Get incomplete broadcasts that are not bound to the active stream.
     *
     * @param  City  $city  City whose YouTube broadcasts should be queried.
     * @return list<Google_Service_YouTube_LiveBroadcast> Incomplete broadcasts not bound to the active stream.
     */
    public static function getInactive(City $city): array
    {
        $activeStreamId = $city->youtube_active_stream_id ?? '';
        if ($activeStreamId === '' || ! YoutubeIntegration::isConfigured()) {
            return [];
        }
        $broadcasts = [];

        foreach (self::listOwnBroadcasts($city, 'id,snippet,status,contentDetails') as $broadcastItem) {
            /** @var LiveBroadcast $broadcastItem */
            if ($broadcastItem->getContentDetails()->boundStreamId !== $activeStreamId && $broadcastItem->getStatus()->getLifeCycleStatus() !== 'complete') {
                // Das Google-Modell kennt keine deklarierte service-Eigenschaft.
                /** @var string $serviceProperty */
                $serviceProperty = 'service';
                $broadcastItem->{$serviceProperty} = Service::where('youtube_url', 'https://youtu.be/'.$broadcastItem->getId())->first();
                $broadcasts[] = $broadcastItem;

            }
        }

        return $broadcasts;

    }

    /**
     * Activate this broadcast and move other active broadcasts to the passive stream.
     */
    public function activate(): void
    {
        $city = $this->getCity();
        if ($city === null) {
            throw new \RuntimeException('Dem Stream ist keine Kirchengemeinde zugeordnet.');
        }
        $this->authenticate($city);
        $activeStreamId = $city->youtube_active_stream_id ?? '';

        $broadcast = $this->getLiveBroadcast();

        $this->liveBroadcasts()->bind($broadcast->getId(), 'id,snippet,status', ['streamId' => $city->youtube_active_stream_id]);
        /** @var LiveBroadcastListResponse $broadcastsResponse */
        $broadcastsResponse = $this->liveBroadcasts()->listLiveBroadcasts(
            'id,snippet,contentDetails',
            ['id' => $broadcast->getId()]
        );
        /** @var LiveBroadcast $broadcast */
        $broadcast = $broadcastsResponse->getItems()[0];

        if ($city->youtube_auto_startstop === true) {
            $contentDetails = $broadcast->getContentDetails();
            if ((! $contentDetails->getEnableAutoStart()) || (! $contentDetails->getEnableAutoStop())) {
                $contentDetails->setEnableAutoStart(true);
                $contentDetails->setEnableAutoStop(true);
                $broadcast->setContentDetails($contentDetails);
                $this->liveBroadcasts()->update('snippet,contentDetails', $broadcast);
            }
        }

        // set all others to passive:
        /** @var LiveBroadcastListResponse $broadcastsResponse */
        $broadcastsResponse = $this->liveBroadcasts()->listLiveBroadcasts(
            'id,snippet,status,contentDetails',
            ['mine' => true, 'maxResults' => 255]
        );
        foreach ($broadcastsResponse->getItems() as $item) {
            /** @var LiveBroadcast $item */
            if (($item->getId() !== $broadcast->getId())
                && ($item->getStatus()->getLifeCycleStatus() !== 'complete')
                && ($item->getContentDetails()->getBoundStreamId() === $activeStreamId)) {
                try {
                    $this->liveBroadcasts()->bind($item->getId(), 'id,snippet,status', ['streamId' => $city->youtube_passive_stream_id]);
                } catch (Exception $e) {
                    report($e);
                }
            }
        }

    }

    /**
     * Return the city associated with the broadcast.
     */
    public function getCity(): ?City
    {
        return $this->city;
    }

    /**
     * Associate the broadcast with a city.
     *
     * @param  City|null  $city  City whose YouTube account should be used.
     */
    public function setCity(?City $city): void
    {
        $this->city = $city;
    }
}
