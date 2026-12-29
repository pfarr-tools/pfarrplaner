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
use Google\Service\YouTube\LiveBroadcast;
use Google\Service\YouTube\Resource\Channels;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Konsolenbefehl zur nicht verändernden Prüfung der YouTube-Integration.
 *
 * Für jede konfigurierte Gemeinde prüft der Befehl die vorhandenen Zugangsdaten,
 * den Token-Abruf, den API-Zugriff, die Anzahl der auf den aktiven
 * Streamschlüssel gebundenen unvollständigen Übertragungen sowie den nächsten
 * Gottesdienst mit YouTube-Übertragung. Dabei wird kontrolliert, ob genau eine
 * unvollständige Übertragung dem aktiven Streamschlüssel zugeordnet ist, ob die
 * Übertragung des nächsten Gottesdienstes denselben Schlüssel verwendet und ob
 * die konfigurierten Auto-Start-/Auto-Stopp-Einstellungen gesetzt sind.
 */
class CheckYoutube extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'youtube:check {city? : Optional city ID to check instead of all configured cities}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check YouTube connectivity, tokens and next service configuration';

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
     * @return int Exit code: failure when at least one check fails.
     */
    public function handle(): int
    {
        $cities = $this->selectCities();
        if ($cities === null) {
            return self::FAILURE;
        }

        if ($cities->isEmpty()) {
            $this->output('No cities with YouTube configuration found.');

            return self::SUCCESS;
        }

        if (! YoutubeIntegration::isConfigured()) {
            $this->output(
                'YouTube integration is not configured '
                .'(GOOGLE_APP_CLIENT_ID / GOOGLE_APP_CLIENT_SECRET missing).'
            );

            return self::FAILURE;
        }

        $this->output('YouTube check');
        $summary = ['passed' => 0, 'warnings' => 0, 'failed' => 0];

        foreach ($cities as $city) {
            $result = $this->checkCity($city);
            if ($result['failed'] > 0) {
                $summary['failed']++;
            } elseif ($result['warnings'] > 0) {
                $summary['warnings']++;
            } else {
                $summary['passed']++;
            }
        }

        $this->output('');
        $this->output(
            'Summary: '.count($cities).' cities checked, '
            .$summary['passed'].' passed, '
            .$summary['warnings'].' with warnings, '
            .$summary['failed'].' failed.'
        );

        return $summary['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Select the explicitly requested city or all cities with YouTube configuration.
     *
     * @return EloquentCollection<int, City>|null Selected cities or null after printing an error.
     */
    private function selectCities(): ?EloquentCollection
    {
        $cityArgument = $this->argument('city');
        if ($cityArgument !== null && $cityArgument !== '') {
            if (! is_string($cityArgument) || ! ctype_digit($cityArgument)) {
                $this->output('City ID must be a positive number.');

                return null;
            }

            $city = City::find((int) $cityArgument);
            if (! $city instanceof City) {
                $this->output('City with ID '.$cityArgument.' not found.');

                return null;
            }

            return new EloquentCollection([$city]);
        }

        return $this->configuredCitiesQuery()->get();
    }

    /**
     * Return cities that have any YouTube-related configuration stored.
     *
     * @return Builder<City> Query for configured cities.
     */
    private function configuredCitiesQuery(): Builder
    {
        return City::query()
            ->where(function (Builder $query): void {
                $query->where('google_refresh_token', '!=', '')
                    ->orWhere('google_access_token', '!=', '')
                    ->orWhere('youtube_channel_url', '!=', '')
                    ->orWhere('youtube_active_stream_id', '!=', '')
                    ->orWhere('youtube_passive_stream_id', '!=', '');
            })
            ->orderBy('name');
    }

    /**
     * Check configuration, connection and next service for one city.
     *
     * @param  City  $city  City to check.
     * @return array{failed: int, warnings: int} Number of failed checks and warnings.
     */
    private function checkCity(City $city): array
    {
        $failed = 0;
        $warnings = 0;

        $this->output('');
        $this->output('City: '.$city->name.' (ID: '.$city->id.')');

        $activeStreamId = $city->youtube_active_stream_id ?? '';
        $passiveStreamId = $city->youtube_passive_stream_id ?? '';
        $autoStartStop = $city->youtube_auto_startstop === true;

        $this->output('  Configuration');
        if ($activeStreamId === '') {
            $this->output('    [FAIL] Active stream key: missing');
            $failed++;
        } else {
            $this->output('    [OK] Active stream key: configured');
        }

        if ($passiveStreamId === '') {
            $this->output('    [FAIL] Passive stream key: missing');
            $failed++;
        } else {
            $this->output('    [OK] Passive stream key: configured');
        }

        if (($city->youtube_channel_url ?? '') === '') {
            $this->output('    [WARN] Channel URL: not configured');
            $warnings++;
        } else {
            $this->output('    [OK] Channel URL: configured');
        }

        $this->output(
            '    [OK] Auto start/stop: '.($autoStartStop ? 'enabled' : 'disabled')
        );

        $this->output('  Connection');
        $integration = $this->authenticateCity($city, $failed);
        if ($integration === null) {
            $this->output('  Next service');
            $this->output('    [SKIP] Skipped because authentication failed.');
            $this->printCityResult($failed, $warnings);

            return ['failed' => $failed, 'warnings' => $warnings];
        }

        if (! $this->checkApiConnection($integration, $failed)) {
            $this->output('  Next service');
            $this->output('    [SKIP] Skipped because the YouTube API connection failed.');
            $this->printCityResult($failed, $warnings);

            return ['failed' => $failed, 'warnings' => $warnings];
        }

        $this->checkActiveBroadcasts($integration, $activeStreamId, $failed);
        $this->checkNextService($city, $integration, $activeStreamId, $passiveStreamId, $autoStartStop, $failed, $warnings);
        $this->printCityResult($failed, $warnings);

        return ['failed' => $failed, 'warnings' => $warnings];
    }

    /**
     * Verify the city's refresh token and obtain an authenticated YouTube integration.
     *
     * @param  City  $city  City whose token should be checked.
     * @param  int  $failed  Counter incremented when authentication fails.
     * @return YoutubeIntegration|null Authenticated integration or null on failure.
     */
    private function authenticateCity(City $city, int &$failed): ?YoutubeIntegration
    {
        $refreshToken = $city->google_refresh_token;
        if (! is_string($refreshToken) || trim($refreshToken) === '') {
            $this->output('    [FAIL] Refresh token: missing');
            $failed++;

            return null;
        }

        $this->output('    [OK] Refresh token: present');

        try {
            $integration = $this->integrationForCity($city);
            $this->output('    [OK] Token refresh: valid');

            return $integration;
        } catch (\Throwable $exception) {
            $this->output('    [FAIL] Token refresh: failed ('.$this->exceptionDescription($exception).')');
            $failed++;

            return null;
        }
    }

    /**
     * Obtain the YouTube integration used to check a city.
     *
     * Separate method so tests can replace the network-backed implementation.
     *
     * @param  City  $city  City whose credentials should be used.
     * @return YoutubeIntegration Authenticated integration.
     */
    protected function integrationForCity(City $city): YoutubeIntegration
    {
        return YoutubeIntegration::get($city);
    }

    /**
     * Verify that an authenticated API request reaches YouTube and returns a channel.
     *
     * @param  YoutubeIntegration  $integration  Authenticated integration.
     * @param  int  $failed  Counter incremented when the API check fails.
     * @return bool Whether the API connection works.
     */
    private function checkApiConnection(YoutubeIntegration $integration, int &$failed): bool
    {
        try {
            /** @var Channels $channelsResource */
            $channelsResource = $integration->getYoutube()->channels;
            $response = $channelsResource->listChannels('id,snippet', ['mine' => true]);
            $items = $response->getItems();
            if (count($items) === 0) {
                $this->output('    [FAIL] YouTube API: connected, but no channel was returned');
                $failed++;

                return false;
            }

            $channel = $items[0];
            $channelTitle = $channel->getSnippet()?->getTitle() ?? '';
            $channelId = $channel->getId() ?? '';
            $details = $channelTitle !== '' ? $channelTitle : 'unknown channel';
            if ($channelId !== '') {
                $details .= ', '.$channelId;
            }
            $this->output('    [OK] YouTube API: connection works ('.$details.')');

            return true;
        } catch (\Throwable $exception) {
            $this->output(
                '    [FAIL] YouTube API: connection failed ('.$this->exceptionDescription($exception).')'
            );
            $failed++;

            return false;
        }
    }

    /**
     * Verify that exactly one incomplete broadcast is bound to the active stream key.
     *
     * Mirrors the streaming troubleshooter: completed broadcasts are ignored and a
     * missing or additional active broadcast is reported as a failure.
     *
     * @param  YoutubeIntegration  $integration  Authenticated integration.
     * @param  string  $activeStreamId  Configured active stream key.
     * @param  int  $failed  Counter incremented when the check fails.
     */
    private function checkActiveBroadcasts(
        YoutubeIntegration $integration,
        string $activeStreamId,
        int &$failed,
    ): void {
        $this->output('  Active streams');

        if ($activeStreamId === '') {
            $this->output(
                '    [SKIP] Active broadcasts: skipped because active stream key is missing.'
            );

            return;
        }

        try {
            /** @var LiveBroadcasts $liveBroadcasts */
            $liveBroadcasts = $integration->getYoutube()->liveBroadcasts;
            $response = $liveBroadcasts->listLiveBroadcasts(
                'id,contentDetails,status',
                ['mine' => true, 'maxResults' => 255]
            );
        } catch (\Throwable $exception) {
            $this->output(
                '    [FAIL] Active broadcasts: lookup failed ('
                .$this->exceptionDescription($exception).')'
            );
            $failed++;

            return;
        }

        $activeBroadcastIds = [];
        foreach ($response->getItems() as $item) {
            /** @var LiveBroadcast $item */
            $contentDetails = $item->getContentDetails();
            $status = $item->getStatus();
            $lifecycleStatus = $status !== null
                ? ($status->getLifeCycleStatus() ?? '')
                : '';
            $boundStreamId = $contentDetails !== null
                ? ($contentDetails->getBoundStreamId() ?? '')
                : '';
            if ($boundStreamId === $activeStreamId && $lifecycleStatus !== 'complete') {
                $activeBroadcastIds[] = (string) ($item->getId() ?? 'unknown');
            }
        }

        $count = count($activeBroadcastIds);
        if ($count === 1) {
            $this->output(
                '    [OK] Active broadcasts: exactly one broadcast bound to active stream key ('
                .$activeBroadcastIds[0].')'
            );

            return;
        }

        if ($count === 0) {
            $this->output(
                '    [FAIL] Active broadcasts: no incomplete broadcast bound to active stream key'
            );
        } else {
            $this->output(
                '    [FAIL] Active broadcasts: '.$count.' broadcasts bound to active stream key ('
                .implode(', ', $activeBroadcastIds).')'
            );
        }
        $failed++;
    }

    /**
     * Check the next future service's broadcast stream key and auto start/stop settings.
     *
     * @param  City  $city  City being checked.
     * @param  YoutubeIntegration  $integration  Authenticated integration.
     * @param  string  $activeStreamId  Configured active stream key.
     * @param  string  $passiveStreamId  Configured passive stream key.
     * @param  bool  $autoStartStop  Whether auto start/stop is configured for the city.
     * @param  int  $failed  Counter incremented on failed checks.
     * @param  int  $warnings  Counter incremented on warnings.
     */
    private function checkNextService(
        City $city,
        YoutubeIntegration $integration,
        string $activeStreamId,
        string $passiveStreamId,
        bool $autoStartStop,
        int &$failed,
        int &$warnings,
    ): void {
        $this->output('  Next service');
        $service = $this->nextServiceForCity($city);
        if ($service === null) {
            $this->output('    [WARN] No future service with YouTube broadcast found');
            $warnings++;

            return;
        }

        $this->output(
            '    Service: #'.$service->id.' ('.$service->formatTime('YYYY-MM-DD HH:mm').')'
        );

        $videoId = YoutubeHelper::getCode($service->youtube_url ?? '');
        if ($videoId === '') {
            $this->output('    [FAIL] Broadcast URL: no valid YouTube video ID');
            $failed++;

            return;
        }

        try {
            /** @var LiveBroadcasts $liveBroadcasts */
            $liveBroadcasts = $integration->getYoutube()->liveBroadcasts;
            $broadcasts = $liveBroadcasts->listLiveBroadcasts(
                'id,contentDetails',
                ['id' => $videoId]
            );
        } catch (\Throwable $exception) {
            $this->output(
                '    [FAIL] Broadcast lookup: failed ('.$this->exceptionDescription($exception).')'
            );
            $failed++;

            return;
        }

        $items = $broadcasts->getItems();
        if (count($items) === 0) {
            $this->output('    [FAIL] Broadcast: not found on YouTube (video: '.$videoId.')');
            $failed++;

            return;
        }

        $broadcast = $items[0];
        $contentDetails = $broadcast->getContentDetails();
        $this->output('    [OK] Broadcast: found ('.$broadcast->getId().')');

        $boundStreamId = $contentDetails->getBoundStreamId();
        if ($activeStreamId === '') {
            $this->output('    [FAIL] Stream key: active stream key is not configured');
            $failed++;
        } elseif ($boundStreamId === $activeStreamId) {
            $this->output('    [OK] Stream key: active');
        } elseif ($boundStreamId === $passiveStreamId) {
            $this->output('    [FAIL] Stream key: bound to passive key instead of active');
            $failed++;
        } elseif ($boundStreamId === null || $boundStreamId === '') {
            $this->output('    [FAIL] Stream key: no stream key bound, expected active');
            $failed++;
        } else {
            $this->output(
                '    [FAIL] Stream key: bound to '.$boundStreamId.', expected active ('.$activeStreamId.')'
            );
            $failed++;
        }

        if (! $autoStartStop) {
            $this->output('    [OK] Auto start/stop: not configured');

            return;
        }

        $autoStart = $contentDetails->getEnableAutoStart() === true;
        $autoStop = $contentDetails->getEnableAutoStop() === true;
        if ($autoStart && $autoStop) {
            $this->output('    [OK] Auto start/stop: enabled');

            return;
        }

        $this->output(
            '    [FAIL] Auto start/stop: expected enabled, found start='
            .($autoStart ? 'enabled' : 'disabled')
            .', stop='.($autoStop ? 'enabled' : 'disabled')
        );
        $failed++;
    }

    /**
     * Return the next future service with a YouTube broadcast for a city.
     *
     * @param  City  $city  City whose services should be inspected.
     * @return Service|null Next future service or null when none exists.
     */
    private function nextServiceForCity(City $city): ?Service
    {
        $services = Service::inCity($city)
            ->where('youtube_url', '!=', '')
            ->ordered()
            ->get();
        $now = Carbon::now();
        foreach ($services as $service) {
            if ($service->dateTime() >= $now) {
                return $service;
            }
        }

        return null;
    }

    /**
     * Print the final result line for one city.
     *
     * @param  int  $failed  Number of failed checks.
     * @param  int  $warnings  Number of warnings.
     */
    private function printCityResult(int $failed, int $warnings): void
    {
        if ($failed > 0) {
            $this->output(
                '  Result: FAIL ('.$failed.' '.($failed === 1 ? 'problem' : 'problems').')'
            );

            return;
        }

        if ($warnings > 0) {
            $this->output(
                '  Result: WARN ('.$warnings.' '.($warnings === 1 ? 'warning' : 'warnings').')'
            );

            return;
        }

        $this->output('  Result: OK');
    }

    /**
     * Build a concise exception description without stack trace output.
     *
     * @param  \Throwable  $exception  Failure to describe.
     * @return string Exception class, code and message.
     */
    private function exceptionDescription(\Throwable $exception): string
    {
        $description = $exception::class;
        if ($exception->getCode() !== 0) {
            $description .= ', code '.$exception->getCode();
        }
        $message = trim($exception->getMessage());
        if ($message !== '') {
            $description .= ': '.$message;
        }

        return $description;
    }
}
