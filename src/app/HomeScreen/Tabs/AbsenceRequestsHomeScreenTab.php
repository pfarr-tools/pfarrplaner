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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\JsonResource;

/** Home screen tab for absence requests. */
class AbsenceRequestsHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Urlaubsanträge';

    protected $description = 'Zeigt zu bearbeitende Urlaubsanträge';

    /**
     * @var Builder<Absence>
     */
    protected $checkQuery = null;

    /**
     * @var Builder<Absence>
     */
    protected $approveQuery = null;

    /**
     * Baut beim Erzeugen des Reiters die Abfragen für beide Workflow-Stufen auf.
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
     * Liefert den Titel des Reiters für zu bearbeitende Urlaubsanträge.
     *
     * @return string Angezeigter Titel.
     */
    public function getTitle(): string
    {
        return parent::getTitle();
    }

    /**
     * Ergänzt die View-Daten um die zu prüfenden und zu genehmigenden Anträge.
     *
     * @param  array<string, mixed>  $data  Zusätzliche View-Daten.
     * @return mixed Gerenderte Reiterinhalte.
     */
    public function getContent($data = [])
    {
        $data['check'] = $this->checkQuery->get();
        $data['approve'] = $this->approveQuery->get();

        return parent::getContent($data);
    }

    /**
     * Ergänzt die Reiterdaten um beide Antragslisten und die Gesamtanzahl.
     *
     * @param  array<string, mixed>  $data  Zusätzliche Reiterdaten.
     * @return array<string, mixed>|JsonResource Reiterdaten mit check, approve und count.
     */
    public function toArray($data = [])
    {
        $data['check'] = $this->checkQuery->get();
        $data['approve'] = $this->approveQuery->get();
        $data['count'] = count($data['check']) + count($data['approve']);

        return parent::toArray($data);
    }

    /**
     * Build the queries
     *
     * @return void
     */
    public function buildQueries()
    {
        $userId = $this->user()->id;

        $this->checkQuery = Absence::whereHas('user', function (Builder $query) use ($userId): void {
            $query->whereHas('vacationAdmins', function (Builder $query2) use ($userId): void {
                $query2->where('related_user_id', $userId);
            })->where('workflow_status', 0);
        });
        $this->approveQuery = Absence::with(['checkedBy'])
            ->whereHas('user', function (Builder $query) use ($userId): void {
                $query->whereHas('vacationApprovers', function (Builder $query2) use ($userId): void {
                    $query2->where('related_user_id', $userId);
                })->where('workflow_status', 1);
            });
    }
}
