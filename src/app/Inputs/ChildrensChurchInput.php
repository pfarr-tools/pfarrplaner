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

namespace App\Inputs;

use App\Models\Location;
use App\Models\Service;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class ChildrensChurchInput
 */
class ChildrensChurchInput extends AbstractInput
{
    /**
     * @var string
     */
    public $title = 'Kinderkirche';

    public $description = 'Plan für die Kinderkirche bearbeiten';

    /**
     * Prüft, ob der angemeldete Benutzer den Kinderkirche-Plan bearbeiten darf.
     *
     * @return bool Wahr bei Vorhandensein der Berechtigung `gd-kinderkirche-bearbeiten`.
     */
    public function canEdit(): bool
    {
        return Auth::user()?->can(RoleService::PERMISSION_SERVICE_CHILDREN) ?? false;
    }

    /**
     * @return Response
     */
    public function setup(Request $request)
    {
        $user = Auth::user();
        abort_unless($user !== null, 403);
        $cities = $user->cities;
        $locations = Location::inCities($cities->pluck('id'))->get();

        return Inertia::render('Inputs/ChildrensChurch/Setup', compact('cities', 'locations'));
    }

    /**
     * @return Response
     */
    public function input(Request $request)
    {
        /** @var array{from: string, to: string, cities: array<int, int>, locations: array<int, int>} $setup */
        $setup = $request->validate(
            [
                'from' => 'required|date_format:d.m.Y',
                'to' => 'required|date_format:d.m.Y',
                'cities.*' => 'required|exists:cities,id',
                'locations.*' => 'nullable|exists:locations,id',
            ]
        );

        $locations = Location::inCities($setup['cities'])->get();

        $from = Carbon::createFromFormat('d.m.Y', $setup['from']);
        $to = Carbon::createFromFormat('d.m.Y', $setup['to']);
        abort_unless($from !== null && $to !== null, 422);

        $query = Service::with(['city'])
            ->select('services.slug')
            ->between(
                $from,
                $to
            )
            ->inCities($setup['cities'])
            ->ordered();

        if (count($setup['locations'] ?? []) > 0) {
            $query->whereIn('services.location_id', $setup['locations']);
        }

        $serviceSlugs = $query->pluck('slug');

        return Inertia::render('Inputs/ChildrensChurch/Form', compact('serviceSlugs'));
    }

    /**
     * @return JsonResponse|void
     */
    public function save(Request $request)
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate([
            'id' => 'required|exists:services,id',
            'cc' => 'nullable|bool',
            'cc_location' => 'nullable|string',
            'cc_alt_time' => 'nullable|string',
            'cc_lesson' => 'nullable|string',
            'cc_staff' => 'nullable|string',
        ]);
        $service = Service::query()->whereKey($data['id'])->first();
        if ($service === null) {
            abort(404);
        }
        unset($data['id']);
        if (! (bool) $data['cc']) {
            $data['cc_location'] = '';
            $data['cc_alt_time'] = '';
            $data['cc_lesson'] = '';
            $data['cc_staff'] = '';
        }
        $service->update($data);

        return response()->json($service->slug);
    }
}
