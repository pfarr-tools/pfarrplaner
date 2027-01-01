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

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Integrations\KonfiApp\KonfiAppIntegration;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Exception;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class KonfiAppQRReport
 */
class KonfiAppQRReport extends AbstractPDFDocumentReport
{
    public const FILE_SIGNATURE = '50';

    public const FILE_TITLE = 'QR-Codes KonfiApp';

    /**
     * @var string
     */
    public $title = 'QR-Codes für Gottesdienste';

    /**
     * @var string
     */
    public $group = 'Konfi';

    /**
     * @var string
     */
    public $description = 'QR Codes für Gottesdienste, die von den Konfis mit der KonfiApp gescannt werden können.';

    protected $inertia = true;

    /**
     * Only active if at least one of the user's cities has KonfiApp integration
     */
    public function isActive(): bool
    {
        $isActive = false;
        foreach ($this->authenticatedUser()->cities as $city) {
            $isActive = $isActive || ($city->konfiapp_apikey ?? '') !== '';
        }

        return $isActive;
    }

    /**
     * @return Application|Factory|View|Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->writableCities->reject(function (City $item): bool {
            return ($item->konfiapp_apikey ?? '') === '';
        });

        return Inertia::render('Report/KonfiAppQR/Setup', compact('cities'));
    }

    /**
     * @return mixed
     *
     * @throws Exception
     */
    public function render(Request $request)
    {
        /** @var array{city: int, start: string, end: string, copies: int} $data */
        $data = $request->validate(
            [
                'city' => 'required|int|exists:cities,id',
                'start' => 'required|date|date_format:Y-m-d',
                'end' => 'required|date|date_format:Y-m-d',
                'copies' => 'required|int',
            ]
        );

        $cityId = (int) $data['city'];
        $allServices = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance(Carbon::parse($data['start']))->startOfDay()->utc(),
                end: CarbonImmutable::instance(Carbon::parse($data['end']))->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: [$cityId],
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static function (Service $service) use ($cityId): bool {
                $qr = $service->getAttribute('konfiapp_event_qr');

                return $service->event_class === 'service'
                    && (int) $service->city_id === $cityId
                    && is_scalar($qr)
                    && trim((string) $qr) !== '';
            },
        );

        // group by location
        $services = [];
        $service = null;
        foreach ($allServices as $service) {
            $services[$service->locationText()][] = $service;
        }
        ksort($services);

        if (count($services) === 0) {
            return redirect()->route('reports.setup', 'konfiAppQR');
        }
        $lastService = $allServices->last();
        if (! $lastService instanceof Service) {
            return redirect()->route('reports.setup', 'konfiAppQR');
        }

        $types = KonfiAppIntegration::get(City::findOrFail((int) $data['city']))->listEventTypes();

        return $this->sendToFile(
            FileNameService::make(
                self::FILE_TITLE,
                'pdf',
                static::FILE_SIGNATURE,
                $lastService->trueDate()),
            [
                'services' => $services,
                'types' => $types,
                'copies' => $data['copies'],
            ],
            ['format' => 'A4-L']
        );
    }

    /**
     * @return mixed
     *
     * @throws Exception
     */
    public function single(Request $request)
    {
        $serviceId = $request->input('service');
        abort_unless(is_int($serviceId) || is_string($serviceId), 404);
        $service = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                sourceIds: [(string) $serviceId],
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static fn (Service $candidate): bool => $candidate->event_class === 'service',
            limit: 1,
        )->first();
        abort_unless($service instanceof Service, 404);
        $services[$service->locationText()][] = $service;
        $city = $service->city;
        if ($city === null) {
            abort(404);
        }
        $types = KonfiAppIntegration::get($city)->listEventTypes();
        $copies = $request->input('copies', 1);

        return $this->sendToFile(
            $service->trueDate()->format('Ymd').' QR-Code.pdf',
            [
                'services' => $services,
                'types' => $types,
                'copies' => $copies,
            ],
            ['format' => 'A4-L']
        );
    }
}
