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

namespace App\Reports;

use App\Models\People\User;
use App\Models\Service;
use App\Services\FileNameService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class PersonReport
 */
class PersonReport extends AbstractPDFDocumentReport
{
    public const FILE_SIGNATURE = '50.0';

    public const FILE_TITLE = 'Gottesdienstliste';

    /**
     * @var string
     */
    public $title = 'Alle Gottesdienste einer Person';

    /**
     * @var string
     */
    public $group = 'Listen';

    /**
     * @var string
     */
    public $description = 'Liste mit allen Gottesdiensten, für die eine bestimmte Person eingeteilt ist';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $users = User::visibleFor($this->authenticatedUser())->get();

        return Inertia::render('Report/Person/Setup', compact('users'));
    }

    /**
     * @return mixed
     */
    public function render(Request $request)
    {
        /** @var array{person: int|array<int, int>, start: string, end: string} $data */
        $data = $request->validate(
            [
                'person' => 'required|int|exists:users,id',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );

        $userIds = is_array($data['person']) ? $data['person'] : [$data['person']];
        $users = User::whereIn('id', $userIds)->get();

        $highlight = $request->input('highlight');
        $highlight = is_string($highlight) ? $highlight : '';

        $services = Service::with(['location'])
            ->between(Carbon::parse($data['start']), Carbon::parse($data['end']))
            ->whereHas(
                'participants',
                function (Builder $query) use ($userIds): void {
                    $query->whereIn('user_id', $userIds);
                }
            )->ordered()
            ->get();

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$highlight,
                'pdf',
                static::FILE_SIGNATURE,
                [$data['start'], $data['end']]),
            [
                'start' => $request->input('start'),
                'end' => $request->input('end'),
                'highlight' => $users,
                'services' => $services,
            ],
            ['format' => 'A4']
        );
    }
}
