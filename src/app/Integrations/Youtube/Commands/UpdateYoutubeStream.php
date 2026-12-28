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

namespace App\Integrations\Youtube\Commands;

use App\Helpers\YoutubeHelper;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use Carbon\Carbon;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Konsolenbefehl zum Aktualisieren der YouTube-Stream-Schlüssel und Start-/Stopp-Optionen.
 *
 * Für jede Gemeinde wird der nächste Gottesdienst mit dem aktiven und alle folgenden mit dem
 * passiven Schlüssel verknüpft. Sofern die Gemeinde automatischen Start und Stopp erlaubt,
 * werden diese Optionen entsprechend gesetzt. Die Konsolenausgabe ist nach Gemeinden und
 * Diensten gegliedert und bestätigt ausdrücklich den Zustand des nächsten Gottesdienstes.
 */
class UpdateYoutubeStream extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'youtube:update';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update streaming keys on youtube';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Write a message to the console output.
     *
     * @param  string  $s  Message to write.
     */
    protected function output(string $s): void
    {
        $this->line($s);
    }

    /**
     * Execute the console command.
     *
     * @return int Exit code.
     */
    public function handle(): int
    {
        if (! YoutubeIntegration::isConfigured()) {
            $this->output('Google-YouTube-Integration ist nicht konfiguriert; nichts zu tun.');

            return self::SUCCESS;
        }

        $this->output('YouTube livestream update');

        $cities = City::where('google_access_token', '!=', '')->get();
        if ($cities->isEmpty()) {
            $this->output('No cities with Google access token found.');
        }

        foreach ($cities as $city) {
            $this->updateCity($city);
        }

        return self::SUCCESS;
    }

    /**
     * Update all YouTube broadcasts of a city and print a structured status report.
     *
     * @param  City  $city  City whose broadcasts should be updated.
     */
    private function updateCity(City $city): void
    {
        $this->output('');
        $this->output('City: '.$city->name);

        $activeStreamId = $city->youtube_active_stream_id ?? '';
        $passiveStreamId = $city->youtube_passive_stream_id ?? '';
        if ($activeStreamId === '') {
            $this->output('  Skipped: no active stream key configured.');
            $this->output('');

            return;
        }

        if ($passiveStreamId === '') {
            $this->output('  Skipped: no passive stream key configured.');
            $this->output('');

            return;
        }

        $this->output(
            '  Stream keys: active='.$activeStreamId.' / passive='.$passiveStreamId
        );

        $services = Service::inCity($city)
            ->where('youtube_url', '!=', '')
            ->ordered()
            ->get();
        if ($services->isEmpty()) {
            $this->output('  No services with YouTube broadcasts found.');
            $this->output('');

            return;
        }

        try {
            $youtube = YoutubeIntegration::get($city);
        } catch (\Throwable $exception) {
            Log::warning(
                'YouTube stream updates skipped for city ID '.$city->id
                .' after authentication failure ('.$exception::class.').'
            );
            $this->output('  Skipped: YouTube authentication failed ('.$exception::class.').');
            $this->output('');

            return;
        }

        $now = Carbon::now();
        $last = null;
        $next = null;
        /** @var list<Service> $future */
        $future = [];
        foreach ($services as $service) {
            if ($service->dateTime() < $now) {
                $last = $service;
            } elseif ($next === null) {
                $next = $service;
            } else {
                $future[] = $service;
            }
        }

        if ($last !== null) {
            $this->reportLastService($last, $youtube);
        }

        if ($next === null) {
            $this->output('  No future service with a YouTube broadcast found.');
            $this->output('');

            return;
        }

        $this->reportNextService($next, $city, $youtube);

        if ($future !== []) {
            $this->output('  Future services:');
            foreach ($future as $service) {
                try {
                    $result = $this->setBroadcastOptions($service, $youtube, false);
                    $this->reportFutureService($service, $result);
                } catch (\Throwable $exception) {
                    $this->logApiFailure($service, $city, $exception);
                    $this->output(
                        '    #'.$service->id.' ('.$service->formatTime('YYYY-MM-DD HH:mm').'): '
                        .'update failed ('.$exception::class.', code '.$exception->getCode().').'
                    );
                }
            }
        }

        $this->output('');
    }

    /**
     * Report whether the most recent past service's YouTube video has ended.
     *
     * @param  Service  $last  Most recent past service with a YouTube broadcast.
     * @param  YoutubeIntegration  $youtube  Authenticated YouTube integration for the service city.
     */
    private function reportLastService(Service $last, YoutubeIntegration $youtube): void
    {
        $label = '  Last service: #'.$last->id.' ('.$last->formatTime('YYYY-MM-DD HH:mm').')';

        try {
            /** @var string $videoId */
            $videoId = YoutubeHelper::getCode($last->youtube_url ?? '');
            /** @var \Google_Service_YouTube_Video|null $lastVideo */
            $lastVideo = $youtube->getVideo($videoId);
            if ($lastVideo === null) {
                $this->output($label.' - video not found.');

                return;
            }

            $this->output($label.($this->videoHasEnded($lastVideo) ? ' has ended.' : ' has not ended yet.'));
        } catch (\Throwable $exception) {
            Log::warning(
                'YouTube last-service status skipped for service ID '.$last->id
                .' in city ID '.($last->city_id ?? 'unknown')
                .' after API failure ('.$exception::class.', code '.$exception->getCode().').'
            );
            $this->output(
                $label.' - status unavailable ('.$exception::class.', code '.$exception->getCode().').'
            );
        }
    }

    /**
     * Configure the next service and print a clear confirmation of its resulting state.
     *
     * @param  Service  $service  Next future service.
     * @param  City  $city  City the service belongs to.
     * @param  YoutubeIntegration  $youtube  Authenticated YouTube integration for the service city.
     */
    private function reportNextService(Service $service, City $city, YoutubeIntegration $youtube): void
    {
        $this->output('  Next service: #'.$service->id.' ('.$service->formatTime('YYYY-MM-DD HH:mm').')');

        try {
            $result = $this->setBroadcastOptions($service, $youtube, true);
            $this->reportNextServiceResult($result);
        } catch (\Throwable $exception) {
            $this->logApiFailure($service, $city, $exception);
            $this->output(
                '    Error: YouTube API update failed ('.$exception::class.', code '.$exception->getCode().').'
            );
            $this->output('    Warning: next service could not be confirmed as active.');
        }
    }

    /**
     * Print the status of the next service and whether it is ready for streaming.
     *
     * @param  array{
     *     found: bool,
     *     streamKey: 'set'|'already-set'|'switched'|'left-alone'|null,
     *     boundStreamId: string|null,
     *     autoStartStop: 'set'|'already-set'|'not-configured'
     * }  $result  Result returned by setBroadcastOptions.
     */
    private function reportNextServiceResult(array $result): void
    {
        if (! $result['found']) {
            $this->output('    Broadcast not found on YouTube - no changes applied.');
            $this->output('    Warning: next service could not be confirmed as active.');

            return;
        }

        $this->output('    Stream key: '.$this->streamKeyStatusText($result, true));
        $this->output(
            '    Auto start/stop: '.$this->autoStartStopStatusText($result['autoStartStop'], true)
        );

        $streamIsActive = in_array($result['streamKey'], ['set', 'already-set', 'switched'], true);
        if (! $streamIsActive) {
            $this->output(
                '    Warning: next service is not active because the broadcast is bound to '
                .($result['boundStreamId'] ?? 'another stream').'; leaving it unchanged.'
            );

            return;
        }

        if ($result['autoStartStop'] === 'not-configured') {
            $this->output('    Confirmed: next service is active. Auto start/stop is not configured.');

            return;
        }

        $this->output('    Confirmed: next service is active and auto start/stop is enabled.');
    }

    /**
     * Print a one-line status for a future service that should use the passive stream key.
     *
     * @param  Service  $service  Future service after the next service.
     * @param  array{
     *     found: bool,
     *     streamKey: 'set'|'already-set'|'switched'|'left-alone'|null,
     *     boundStreamId: string|null,
     *     autoStartStop: 'set'|'already-set'|'not-configured'
     * }  $result  Result returned by setBroadcastOptions.
     */
    private function reportFutureService(Service $service, array $result): void
    {
        $prefix = '    #'.$service->id.' ('.$service->formatTime('YYYY-MM-DD HH:mm').'): ';
        if (! $result['found']) {
            $this->output($prefix.'broadcast not found on YouTube.');

            return;
        }

        $this->output(
            $prefix.$this->streamKeyStatusText($result, false)
            .'; auto start/stop '.$this->autoStartStopStatusText($result['autoStartStop'], false)
        );
    }

    /**
     * Describe how the broadcast is bound to the expected stream key.
     *
     * @param  array{
     *     found: bool,
     *     streamKey: 'set'|'already-set'|'switched'|'left-alone'|null,
     *     boundStreamId: string|null,
     *     autoStartStop: 'set'|'already-set'|'not-configured'
     * }  $result  Result returned by setBroadcastOptions.
     * @param  bool  $active  Whether the active stream key was requested.
     * @return string Human-readable stream key status.
     */
    private function streamKeyStatusText(array $result, bool $active): string
    {
        $target = $active ? 'active' : 'passive';
        $other = $active ? 'passive' : 'active';

        return match ($result['streamKey']) {
            'set' => $target.' (set)',
            'already-set' => $target.' (already set)',
            'switched' => $target.' (switched from '.$other.')',
            'left-alone' => 'left unchanged (bound to '.($result['boundStreamId'] ?? 'unknown').')',
            default => 'stream key not updated',
        };
    }

    /**
     * Describe the auto start/stop configuration state for a broadcast.
     *
     * @param  'set'|'already-set'|'not-configured'  $status  Resulting auto start/stop state.
     * @param  bool  $active  Whether the desired state is enabled.
     * @return string Human-readable auto start/stop status.
     */
    private function autoStartStopStatusText(string $status, bool $active): string
    {
        $state = $active ? 'enabled' : 'disabled';

        return match ($status) {
            'set' => $state.' (set)',
            'already-set' => $state.' (already set)',
            default => 'not configured',
        };
    }

    /**
     * Log an API failure for a service and city without aborting the remaining services.
     *
     * @param  Service  $service  Service whose update failed.
     * @param  City  $city  City the service belongs to.
     * @param  \Throwable  $exception  Failure raised by the YouTube API.
     */
    private function logApiFailure(Service $service, City $city, \Throwable $exception): void
    {
        Log::warning(
            'YouTube stream update skipped for service ID '.$service->id
            .' in city ID '.$city->id.' after API failure ('
            .$exception::class.', code '.$exception->getCode().').'
        );
    }

    /**
     * Check whether YouTube reports an end time for a video's live stream.
     *
     * Videos without live-streaming details have not reported that they ended.
     *
     * @param  \Google_Service_YouTube_Video  $video  Video returned by YouTube.
     * @return bool Whether the video has an actual live-stream end time.
     */
    private function videoHasEnded(\Google_Service_YouTube_Video $video): bool
    {
        return $video->getLiveStreamingDetails()?->actualEndTime !== null;
    }

    /**
     * Configure the broadcast for a service and return what was changed.
     *
     * @param  Service  $service  Service whose broadcast should be configured.
     * @param  YoutubeIntegration  $youtube  Authenticated YouTube integration for the service city.
     * @param  bool  $active  Whether the broadcast should use the active stream key and auto start/stop.
     * @return array{
     *     found: bool,
     *     streamKey: 'set'|'already-set'|'switched'|'left-alone'|null,
     *     boundStreamId: string|null,
     *     autoStartStop: 'set'|'already-set'|'not-configured'
     * } Result with the applied stream key and auto start/stop state.
     */
    private function setBroadcastOptions(Service $service, YoutubeIntegration $youtube, bool $active = true): array
    {
        $result = [
            'found' => false,
            'streamKey' => null,
            'boundStreamId' => null,
            'autoStartStop' => 'not-configured',
        ];

        $city = $service->city;
        if ($city === null) {
            return $result;
        }

        /** @var LiveBroadcasts $liveBroadcasts */
        $liveBroadcasts = $youtube->getYoutube()->liveBroadcasts;
        $broadcasts = $liveBroadcasts->listLiveBroadcasts(
            'id,contentDetails',
            ['id' => YoutubeHelper::getCode($service->youtube_url ?? '')]
        );

        if (count($broadcasts->getItems()) === 0) {
            return $result;
        }

        /** @var \Google_Service_YouTube_LiveBroadcast $broadcast */
        $broadcast = $broadcasts->getItems()[0];
        $contentDetails = $broadcast->getContentDetails();
        $boundStreamId = $contentDetails->getBoundStreamId();
        $result['found'] = true;
        $result['boundStreamId'] = $boundStreamId;

        $targetStreamId = $active
            ? ($city->youtube_active_stream_id ?? '')
            : ($city->youtube_passive_stream_id ?? '');
        $otherStreamId = $active
            ? ($city->youtube_passive_stream_id ?? '')
            : ($city->youtube_active_stream_id ?? '');

        if ($boundStreamId === null) {
            $liveBroadcasts->bind(
                $broadcast->getId(),
                'id,snippet,status',
                ['streamId' => $targetStreamId]
            );
            $result['streamKey'] = 'set';
        } elseif ($boundStreamId === $targetStreamId) {
            $result['streamKey'] = 'already-set';
        } elseif ($boundStreamId === $otherStreamId) {
            $liveBroadcasts->bind(
                $broadcast->getId(),
                'id,snippet,status',
                ['streamId' => $targetStreamId]
            );
            $result['streamKey'] = 'switched';
        } else {
            $result['streamKey'] = 'left-alone';
        }

        if ($city->youtube_auto_startstop === true) {
            if (($contentDetails->getEnableAutoStart() != $active)
                || ($contentDetails->getEnableAutoStop() != $active)) {
                $contentDetails->setEnableAutoStart($active);
                $contentDetails->setEnableAutoStop($active);
                $broadcast->setContentDetails($contentDetails);
                $liveBroadcasts->update('contentDetails', $broadcast);
                $result['autoStartStop'] = 'set';
            } else {
                $result['autoStartStop'] = 'already-set';
            }
        }

        return $result;
    }
}
