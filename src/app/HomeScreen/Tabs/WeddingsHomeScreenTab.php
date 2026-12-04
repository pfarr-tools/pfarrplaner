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

namespace App\HomeScreen\Tabs;

use App\Models\Rites\Wedding;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Startbildschirm-Reiter für anstehende Trauungen.
 *
 * Unterstützt die Filter für eigene Trauungen, absteigende Sortierung und das
 * Ausblenden bereits bearbeiteter Einträge. Die Abfrage wird beim Erzeugen
 * des Reiters aufgebaut.
 */
class WeddingsHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Trauungen';

    protected $description = 'Zeigt die anstehenden Trauungen';

    /**
     * @var Builder<Wedding>
     */
    protected $query = null;

    /**
     * Setzt die Filterkonfiguration und baut die Trauungsabfrage auf.
     *
     * @param  array<string, mixed>  $config  Konfiguration des Reiters.
     * @return void
     */
    public function __construct($config = [])
    {
        $this->setDefaultConfig($config, ['mine' => 0, 'newestFirst' => 0, 'excludeProcessed' => 0]);
        parent::__construct($config);
        $this->query = $this->buildQuery();
    }

    /**
     * Liefert den Titel des Trauungs-Reiters.
     *
     * Mit der Konfiguration mine wird „Meine Trauungen“ statt „Trauungen“
     * zurückgegeben.
     *
     * @return string Angezeigter Titel.
     */
    public function getTitle(): string
    {
        if ((bool) $this->config['mine']) {
            return 'Meine Trauungen';
        }

        return parent::getTitle();
    }

    /**
     * @return int
     */
    public function getCount()
    {
        return $this->query->count();
    }

    /**
     * Ergänzt die View-Daten um die anstehenden Trauungen.
     *
     * @param  array<string, mixed>  $data  Zusätzliche View-Daten.
     * @return mixed Gerenderte Reiterinhalte.
     */
    public function getContent($data = [])
    {
        $data['weddings'] = $this->query->get();

        return parent::getContent($data);
    }

    /**
     * Ergänzt die Reiterdaten um die Trauungen und deren Anzahl.
     *
     * @param  array<string, mixed>  $data  Zusätzliche Reiterdaten.
     * @return array<string, mixed>|JsonResource Reiterdaten mit weddings und count.
     */
    public function toArray($data = [])
    {
        $data['weddings'] = $this->query->get();
        $data['count'] = count($data['weddings']);

        return parent::toArray($data);
    }

    /**
     * Build the query
     *
     * @return Builder<Wedding>
     */
    public function buildQuery()
    {
        $start = Carbon::now()->setTime(0, 0, 0);
        $end = Carbon::now()->addMonths(2);

        $order = (bool) $this->config['newestFirst'] ? 'desc' : 'asc';

        $twoWeeksAgo = Carbon::now()->subWeeks(2);
        $now = Carbon::now();
        $user = $this->user();
        $userId = $user->id;
        $writableCityIds = $user->writableCities->pluck('id');

        $query = Wedding::with(['service'])
            ->select('weddings.*')
            ->join('services', 'weddings.service_id', 'services.id')
            ->whereHas('service', function (Builder $service) use ($twoWeeksAgo, $now, $userId, $writableCityIds) {
                if (! (bool) $this->config['excludeProcessed']) {
                    $service->startingFrom($twoWeeksAgo);
                } else {
                    $service->where(function (Builder $q) use ($now) {
                        $q->startingFrom($now);
                        $q->orWhere('weddings.processed', '!=', 1);
                    });
                }
                if ((bool) $this->config['mine']) {
                    $service->whereHas(
                        'participants',
                        function (Builder $query) use ($userId) {
                            $query->where('user_id', $userId);
                        }
                    );
                } else {
                    $service->inCities($writableCityIds);
                }
            })->orderBy('services.date', $order);

        if ((bool) $this->config['excludeProcessed']) {
            $query->where('processed', '!=', 1);
        }

        return $query;
    }
}
