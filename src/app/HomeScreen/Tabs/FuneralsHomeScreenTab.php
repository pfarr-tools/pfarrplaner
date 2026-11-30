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

use App\Models\Rites\Funeral;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/** Home screen tab or API controller. */
class FuneralsHomeScreenTab extends AbstractHomeScreenTab
{
    protected $title = 'Beerdigungen';

    protected $description = 'Zeigt die anstehenden Beerdigungen';

    /** @var Builder<Funeral> */
    protected $query;

    /**
     *   construct.
     *
     * @return mixed
     */
    public function __construct($config = [])
    {
        $this->setDefaultConfig($config, ['mine' => 0, 'newestFirst' => 0, 'excludeProcessed' => 0]);
        parent::__construct($config);
        $this->query = $this->buildQuery();
    }

    /**
     * Gettitle.
     */
    public function getTitle(): string
    {
        if ((bool) $this->config['mine']) {
            return 'Meine Beerdigungen';
        }

        return parent::getTitle();
    }

    /**
     * Getcount.
     *
     * @return mixed
     */
    public function getCount()
    {
        return $this->query->count();
    }

    /**
     * Getcontent.
     *
     * @return mixed
     */
    public function getContent($data = [])
    {
        $data['funerals'] = $this->query->get();

        return parent::getContent($data);
    }

    /**
     * Toarray.
     *
     * @return mixed
     */
    public function toArray($data = [])
    {
        $data['funerals'] = $this->query->get();
        $data['count'] = count($data['funerals']);

        return parent::toArray($data);
    }

    /**
     * Build the query
     *
     * @return Builder<Funeral>
     */
    public function buildQuery()
    {
        $start = Carbon::now()->setTime(0, 0, 0);
        $end = Carbon::now()->addMonth();

        $order = (bool) $this->config['newestFirst'] ? 'desc' : 'asc';

        // Prepare values that may throw outside the query closures so no
        // checked exception is raised from a callable passed to whereHas().
        $twoWeeksAgo = Carbon::now()->subWeeks(2);
        $now = Carbon::now();
        $user = $this->user();

        $query = Funeral::with(['service'])
            ->select('funerals.*')
            ->join('services', 'funerals.service_id', 'services.id')
            ->whereHas('service', function (Builder $service) use ($twoWeeksAgo, $now, $user): void {
                if (! (bool) $this->config['excludeProcessed']) {
                    $service->startingFrom($twoWeeksAgo);
                } else {
                    $service->where(function (Builder $q) use ($now): void {
                        $q->startingFrom($now);
                        $q->orWhere('funerals.processed', '!=', 1);
                    });
                }
                if ((bool) $this->config['mine']) {
                    $service->whereHas(
                        'participants',
                        function (Builder $query) use ($user): void {
                            $query->where('user_id', $user->id);
                        }
                    );
                } else {
                    $service->inCities($user->writableCities->pluck('id'));
                }
            })->orderBy('services.date', $order);

        return $query;
    }
}
