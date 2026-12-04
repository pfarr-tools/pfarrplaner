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

namespace App\Console\Commands\Registrations;

use App\Models\Seating\Booking;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Löscht Anmeldungen zu Gottesdiensten, die länger als fünf Wochen vergangen sind.
 *
 * Für jeden Gottesdienst mit Anmeldungen wird das Ablaufdatum geprüft;
 * abgelaufene Buchungen werden gelöscht und der Vorgang protokolliert.
 */
class ExpireRegistrations extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'registrations:expire';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Delete registrations from services older than 5 weeks';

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
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $now = Carbon::now();
        $services = Service::with('day')->whereHas('bookings')->get();
        /** @var Service $service */
        foreach ($services as $service) {
            $serviceDate = $service->date;
            if ($serviceDate === null) {
                continue;
            }
            $expiryDate = $serviceDate->copy()->addWeeks(5);
            if ($expiryDate < $now) {
                $bookingCount = count($service->bookings);
                foreach ($service->bookings->pluck('id') as $bookingId) {
                    Booking::query()->whereKey($bookingId)->first()?->delete();
                }
                $this->line('Service #'.$service->id.' ('.$serviceDate->format('d.m.Y').' '.$service->timeText(false).') has '
                            .$bookingCount.' bookings which expired on '.$expiryDate->format('d.m.Y').' --> deleted');
            } else {
                $this->line('Service #'.$service->id.' ('.$serviceDate->format('d.m.Y').' '.$service->timeText(false).') has '
                            .count($service->bookings).' bookings which will expire on '.$expiryDate->format('d.m.Y').' --> keeping');

            }
        }
    }
}
