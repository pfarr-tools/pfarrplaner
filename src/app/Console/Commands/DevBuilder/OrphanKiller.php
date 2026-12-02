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

namespace App\Console\Commands\DevBuilder;

use App\Models\Calendar\External\CalendarConnection;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\Location;
use App\Models\Parish;
use App\Models\Places\StreetRange;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\Service;
use App\Models\Subscription;
use App\Models\UserSetting;
use Illuminate\Console\Command;

/**
 * Löscht verwaiste Datensätze ohne zugehörigen Elternsatz.
 *
 * Geprüft werden unter anderem Abwesenheiten ohne Benutzer sowie Taufen,
 * Beerdigungen und Trauungen ohne Gottesdienst. Gefundene Sätze werden
 * protokolliert und unmittelbar gelöscht.
 */
class OrphanKiller extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'orphans:kill';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove orphaned records';

    protected $orphans = 0;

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
     * Findet und löscht Datensätze ohne zugehörigen Elternsatz.
     *
     * @param  string  $class  Modellklasse, deren Datensätze geprüft werden.
     * @param  string  $relatedClass  Name der Beziehung, die vorhanden sein muss.
     * @return void Gefundene Sätze werden unmittelbar gelöscht.
     */
    public function findOrphans($class, $relatedClass)
    {
        $missingIds = $class::whereDoesntHave($relatedClass)->get()->pluck('id');
        foreach ($missingIds as $missingId) {
            $this->line($class.' #'.$missingId.' doesn\'t have a parent record ('.$relatedClass.')');
            $class::find($missingId)->delete();
            $this->orphans++;
        }
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $orphans = 0;

        // Absence
        $this->findOrphans(Absence::class, 'user');

        // Baptism/Funeral/Wedding
        $this->findOrphans(Baptism::class, 'service');
        $this->findOrphans(Funeral::class, 'service');
        $this->findOrphans(Wedding::class, 'service');

        // Booking
        $this->findOrphans(Booking::class, 'service');

        // CalendarConnection
        $this->findOrphans(CalendarConnection::class, 'user');

        // Location
        $this->findOrphans(Location::class, 'city');

        // Parish
        $this->findOrphans(Parish::class, 'owningCity');

        // Participant
        // $this->findOrphans(Participant::class, 'service');

        // Replacement
        $this->findOrphans(Replacement::class, 'absence');

        // SeatingRow
        $this->findOrphans(SeatingRow::class, 'seatingSection');

        // SeatingSection
        $this->findOrphans(SeatingSection::class, 'location');

        // Service
        $this->findOrphans(Service::class, 'day');

        // StreetRange
        $this->findOrphans(StreetRange::class, 'parish');

        // Subscription
        $this->findOrphans(Subscription::class, 'city');
        $this->findOrphans(Subscription::class, 'user');

        // UserSetting
        $this->findOrphans(UserSetting::class, 'user');

        // morphables: attachment, comment

        $this->line($this->orphans.' orphaned records found and deleted.');
    }
}
