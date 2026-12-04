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

use App\Models\Leave\Absence;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;

/** Home screen tab showing absences and replacements. */
class AbsencesHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Mein Urlaub';

    protected $description = 'Zeigt den eigenen Urlaub und andere Abwesenheiten';

    /**
     * @var Builder<Absence>
     */
    protected $absenceQuery = null;

    /**
     * @var Builder<Replacement>
     */
    protected $replacementQuery = null;

    /**
     * @var Builder<Poolmaster>
     */
    protected $poolmasterQuery = null;

    /**
     * Baut die Abfragen für eigene Abwesenheiten, Vertretungen und Pools auf.
     *
     * @param  array<string, mixed>  $config  Konfiguration des Reiters.
     * @return void
     */
    public function __construct($config = [])
    {
        parent::__construct($config);
        $this->buildQueries();
    }

    /**
     * Liefert den Titel des Reiters für die eigenen Abwesenheiten.
     *
     * @return string Angezeigter Titel.
     */
    public function getTitle(): string
    {
        return parent::getTitle();
    }

    /**
     * Ergänzt die View-Daten um Abwesenheiten, Vertretungen und Pools.
     *
     * @param  array<string, mixed>  $data  Zusätzliche View-Daten.
     * @return mixed Gerenderte Reiterinhalte.
     */
    public function getContent($data = [])
    {
        $data['absences'] = $this->absenceQuery->get();
        $data['replacements'] = $this->replacementQuery->get();
        $data['masteredPools'] = $this->poolmasterQuery->get();

        return parent::getContent($data);
    }

    /**
     * Ergänzt die Reiterdaten um die drei Listen und die Gesamtanzahl.
     *
     * @param  array<string, mixed>  $data  Zusätzliche Reiterdaten.
     * @return array<string, mixed>|JsonResource Reiterdaten mit Abwesenheiten, Vertretungen, Pools und count.
     */
    public function toArray($data = [])
    {
        $data['absences'] = $this->absenceQuery->get();
        $data['replacements'] = $this->replacementQuery->get();
        $data['masteredPools'] = $this->poolmasterQuery->get();
        $data['count'] = count($data['absences']) + count($data['replacements']) + count($data['masteredPools']);

        return parent::toArray($data);
    }

    /**
     * Build the queries
     *
     * @return void
     */
    public function buildQueries()
    {
        $start = Carbon::now()->setTime(0, 0, 0);
        $end = Carbon::now()->addMonth();
        $userId = $this->user()->id;

        $this->absenceQuery = Absence::where('user_id', $userId)->where('to', '>=', now());
        $this->replacementQuery = Replacement::with('absence')
            ->whereHas(
                'users',
                function (Builder $query) use ($userId) {
                    $query->where('users.id', $userId);
                }
            )
            ->where('to', '>=', now())
            ->orderBy('from')
            ->orderBy('to');

        $this->poolmasterQuery = Poolmaster::where('user_id', $userId)
            ->where('end', '>=', now())
            ->orderBy('start');
    }
}
