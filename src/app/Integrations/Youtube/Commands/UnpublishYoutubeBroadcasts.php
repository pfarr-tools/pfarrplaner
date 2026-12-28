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

use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\Places\City;
use App\Models\Service;
use App\Models\Streaming\Broadcast;
use Carbon\Carbon;
use Google\Service\YouTube\Resource\LiveBroadcasts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Konsolenbefehl zum Privatisieren alter YouTube-Übertragungen.
 *
 * Für Gemeinden mit konfiguriertem Kanal und Ablaufgrenze werden die passenden Gottesdienste
 * ermittelt und ihre noch öffentlichen Übertragungen auf privaten Status gesetzt. Die Ausgabe
 * ist nach Gemeinden und Gottesdiensten gegliedert und schließt mit einer Zusammenfassung.
 * Fehlgeschlagene Authentifizierungen werden protokolliert und übersprungen.
 */
class UnpublishYoutubeBroadcasts extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'youtube:unpublish';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Unpublish old youtube videos';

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

        $this->output('YouTube unpublish');

        $cities = City::where('youtube_channel_url', '!=', '')
            ->where('youtube_cutoff_days', '>', 0)
            ->get();
        if ($cities->isEmpty()) {
            $this->output('No cities with YouTube channel URL and cut-off days configured.');

            return self::SUCCESS;
        }

        $stats = [
            'checked' => 0,
            'unpublished' => 0,
            'already_private' => 0,
            'missing' => 0,
            'errors' => 0,
        ];

        foreach ($cities as $city) {
            $this->unpublishCity($city, $stats);
        }

        $this->output('');
        $this->output(
            'Summary: '.$stats['checked'].' broadcasts checked, '
            .$stats['unpublished'].' unpublished, '
            .$stats['already_private'].' already private, '
            .$stats['missing'].' not found, '
            .$stats['errors'].' errors.'
        );

        return self::SUCCESS;
    }

    /**
     * Unpublish outdated YouTube broadcasts of one city and print the results.
     *
     * @param  City  $city  City whose broadcasts should be processed.
     * @param  array{checked: int, unpublished: int, already_private: int, missing: int, errors: int}  $stats  Running counters.
     */
    private function unpublishCity(City $city, array &$stats): void
    {
        $this->output('');
        $this->output('City: '.$city->name);

        try {
            $youtube = YoutubeIntegration::get($city);
        } catch (\Throwable $exception) {
            Log::warning(
                'YouTube unpublish skipped for city ID '.$city->id
                .' after authentication failure ('.$exception::class.').'
            );
            $this->output('  Skipped: YouTube authentication failed ('.$exception::class.').');
            $stats['errors']++;

            return;
        }

        $cutoffDays = $city->youtube_cutoff_days ?? 0;
        $cutoffDate = Carbon::now()->subDays($cutoffDays);
        $this->output('  Cut-off: after '.$cutoffDays.' days (before '.$cutoffDate->format('Y-m-d H:i:s').')');

        $services = Service::inCity($city)
            ->where('youtube_url', '!=', '')
            ->startingFrom($cutoffDate->copy()->subDays(1))
            ->endingAt($cutoffDate)
            ->orderedDesc()
            ->limit(10)
            ->get();

        if ($services->isEmpty()) {
            $this->output('  No services in the cut-off range with YouTube broadcasts.');

            return;
        }

        $this->output('  Services:');
        foreach ($services as $service) {
            $stats['checked']++;
            $this->unpublishService($service, $city, $youtube, $stats);
        }
    }

    /**
     * Unpublish one service's YouTube broadcast if it is still public.
     *
     * @param  Service  $service  Service whose broadcast should be checked.
     * @param  City  $city  City the service belongs to.
     * @param  YoutubeIntegration  $youtube  Authenticated YouTube integration for the city.
     * @param  array{checked: int, unpublished: int, already_private: int, missing: int, errors: int}  $stats  Running counters.
     */
    private function unpublishService(
        Service $service,
        City $city,
        YoutubeIntegration $youtube,
        array &$stats,
    ): void {
        $label = '    #'.$service->id.' ('.$service->formatTime('YYYY-MM-DD HH:mm').')';

        try {
            $broadcastRecord = Broadcast::get($service);
            if ($broadcastRecord === null) {
                $this->output($label.': broadcast not found on YouTube.');
                $stats['missing']++;

                return;
            }

            $broadcast = $broadcastRecord->getLiveBroadcast();
            $pubDate = (new Carbon($broadcast->getSnippet()->getScheduledStartTime()))
                ->shiftTimezone('UTC')->setTimezone('Europe/Berlin');
            $privacyStatus = $broadcast->getStatus()->getPrivacyStatus();

            if ($privacyStatus == 'public') {
                $this->output(
                    $label.': broadcast '.$broadcast->getId()
                    .' ('.$pubDate->format('Y-m-d H:i:s').') is public -> setting private.'
                );

                $status = $broadcast->getStatus();
                $status->setPrivacyStatus('private');
                $broadcast->setStatus($status);

                /** @var LiveBroadcasts $liveBroadcasts */
                $liveBroadcasts = $youtube->getYoutube()->liveBroadcasts;
                $liveBroadcasts->update('snippet,status,contentDetails', $broadcast);
                $stats['unpublished']++;
            } else {
                $this->output(
                    $label.': broadcast '.$broadcast->getId()
                    .' ('.$pubDate->format('Y-m-d H:i:s').') already '
                    .($privacyStatus ?: 'non-public').'.'
                );
                $stats['already_private']++;
            }
        } catch (\Throwable $exception) {
            Log::warning(
                'YouTube unpublish skipped for service ID '.$service->id
                .' in city ID '.$city->id.' after API failure ('
                .$exception::class.', code '.$exception->getCode().').'
            );
            $this->output(
                $label.': update failed ('.$exception::class.', code '.$exception->getCode().').'
            );
            $stats['errors']++;
        }
    }
}
