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

use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Mail\ServiceCreatedMultiple;
use App\Models\Location;
use App\Models\Service;
use App\Models\Subscription;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class MultipleServicesInput
 */
class MultipleServicesInput extends AbstractInput
{
    /**
     * @var string
     */
    public $title = 'Mehrere Gottesdienste';

    public $description = 'Eine ganze Reihe von Gottesdiensten auf einmal anlegen';

    /**
     * Prüft, ob der angemeldete Benutzer mehrere Gottesdienste auf einmal anlegen darf.
     *
     * @return bool Wahr bei Vorhandensein der Berechtigung `gd-bearbeiten`.
     */
    public function canEdit(): bool
    {
        return Auth::user()?->can(RoleService::PERMISSION_SERVICE_EDIT) ?? false;
    }

    /**
     * @return Response
     */
    public function setup(Request $request)
    {
        $eventTypes = [];
        $user = Auth::user();
        abort_unless($user !== null, 403);
        foreach ($user->writableCities as $city) {
            if (is_string($city->konfiapp_apikey) && $city->konfiapp_apikey !== '') {
                $konfiApp = new KonfiAppIntegration($city->konfiapp_apikey);
                $eventTypes[$city->id] = [
                    'types' => $konfiApp->listEventTypes(),
                    'default' => $city->konfiapp_default_type,
                ];
            }
        }

        $locations = Location::inCities($user->writableCities->pluck('id'))->get();

        return Inertia::render('Inputs/MultipleServices/Setup', compact('locations', 'eventTypes'));
    }

    /**
     * @return RedirectResponse
     */
    public function input(Request $request)
    {
        return redirect()->route('inputs.setup', 'multipleServices');
    }

    /**
     * @return RedirectResponse|void
     */
    public function save(Request $request)
    {
        /** @var array{services?: array<array{date: string, time: string, location: int}>, eventType?: int} $data */
        $data = $request->validate([
            'title' => 'nullable|string',
            'services.*.date' => 'date',
            'services.*.time' => 'date_format:H:i',
            'services.*.location' => 'int|exists:locations,id',
            'eventType' => 'nullable|int',
        ]);
        $serviceRecords = [];
        $ctrExisting = $ctrAdded = 0;

        $eventTypes = [];

        foreach ($data['services'] ?? [] as $serviceData) {
            $location = Location::query()->whereKey($serviceData['location'])->first();
            if ($location === null) {
                abort(404);
            }
            $city = $location->city;
            if ($city === null) {
                abort(404);
            }
            $date = Carbon::parse($serviceData['date'], 'UTC')
                ->setTimezone('Europe/Berlin')
                ->setTimeFromTimeString($serviceData['time'])
                ->setTimezone('UTC');

            // check if service already exists
            $existing = Service::select('services.*')
                ->where('location_id', $serviceData['location'])
                ->where('date', $date)
                ->first();

            $service = null;
            if ($existing === null) {
                $service = [
                    'date' => $date,
                    'location_id' => $serviceData['location'],
                    'city_id' => $location->city_id,
                    'description' => '',
                    'need_predicant' => false,
                    'baptism' => false,
                    'eucharist' => false,
                    'offerings_counter1' => '',
                    'offerings_counter2' => '',
                    'offering_goal' => '',
                    'offering_description' => '',
                    'offering_type' => '',
                ];

                // check KonfiApp event types
                if (($data['eventType'] ?? null) !== null && is_string($city->konfiapp_apikey) && $city->konfiapp_apikey !== '') {
                    $service['konfiapp_event_type'] = $data['eventType'];
                }
                $serviceRecords[] = $serviceModel = Service::create($service);

                if (($data['eventType'] ?? null) !== null && is_string($city->konfiapp_apikey) && $city->konfiapp_apikey !== '') {
                    $konfiApp = new KonfiAppIntegration($city->konfiapp_apikey);
                    $serviceModel->update(['konfiapp_event_qr' => $konfiApp->createQRCode($serviceModel)]);
                }

                $ctrAdded++;
            } else {
                $ctrExisting++;
                $serviceRecords[] = $existing;
            }
        }

        foreach ($serviceRecords as $key => $record) {
            $serviceRecords[$key] = $record->load(['location']);
        }

        // use the first service created to create a mass notification
        $service = reset($serviceRecords);
        if ($service !== false) {
            Subscription::send($service, ServiceCreatedMultiple::class, ['services' => $serviceRecords]);
        }

        if ($ctrExisting > 0) {
            return redirect()->route('calendar')->with(
                'warning',
                sprintf(
                    '%d Gottesdienste wurden hinzugefügt. %d Gottesdienste waren bereits vorhanden.',
                    $ctrAdded,
                    $ctrExisting
                )
            );
        } else {
            return redirect()->route('calendar')->with(
                'success',
                sprintf('%d Gottesdienste wurden hinzugefügt.', $ctrAdded)
            );
        }
    }
}
