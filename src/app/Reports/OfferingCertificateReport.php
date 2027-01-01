<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace App\Reports;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\OfferingSettlement;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\OfferingSettlementFinalizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Render an offering certificate for one recorded service.
 */
class OfferingCertificateReport extends AbstractPDFDocumentReport
{
    public const FILE_SIGNATURE = '77.1';

    public const FILE_TITLE = 'Opferurkunde';

    /** @var string Report title. */
    public $title = 'Opferurkunde';

    /** @var string Report group. */
    public $group = 'Opfer';

    /** @var string Report description. */
    public $description = 'Opferurkunde für einen erfassten Gottesdienst';

    protected $inertia = true;

    /**
     * Show services available for the authenticated user's cities.
     *
     * @return Response Report setup page.
     */
    public function setup(): Response
    {
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                cityIds: $this->accessibleCityIds(),
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static function (Service $service): bool {
                if ($service->event_class !== 'service') {
                    return false;
                }
                $amount = $service->getAttribute('offering_amount');

                return is_scalar($amount) && (string) $amount !== '';
            },
            descending: true,
            limit: 100,
        );

        return Inertia::render('Report/OfferingCertificate/Setup', compact('services'));
    }

    /**
     * Render one certificate as a PDF download.
     *
     * @param  Request  $request  Report request.
     * @return mixed PDF download response.
     */
    public function render(Request $request)
    {
        /** @var array{service: int} $data */
        $data = $request->validate(['service' => ['required', 'integer']]);
        $service = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['service'],
                cityIds: $this->accessibleCityIds(),
                sourceIds: [(string) $data['service']],
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static fn (Service $candidate): bool => $candidate->event_class === 'service',
            limit: 1,
        )->first();
        abort_unless($service instanceof Service, 404);
        $settlement = OfferingSettlement::query()
            ->where('service_id', $service->id)
            ->where('status', 'finalized')
            ->latest('revision')
            ->first();
        if ($settlement !== null && app(OfferingSettlementFinalizer::class)->verify($settlement)) {
            abort_unless(is_string($settlement->pdf_path), 404);

            return Storage::download(
                $settlement->pdf_path,
                FileNameService::make(
                    self::FILE_TITLE,
                    'pdf',
                    self::FILE_SIGNATURE,
                    $service->trueDate(),
                    false,
                    $this->authenticatedUser(),
                ),
                ['Content-Type' => 'application/pdf'],
            );
        }
        /** @var City $city */
        $city = $service->city;

        return $this->sendToFile(
            FileNameService::make(
                self::FILE_TITLE.' '.$city->name,
                'pdf',
                self::FILE_SIGNATURE,
                $service->trueDate(),
                false,
                $this->authenticatedUser(),
            ),
            ['service' => $service],
            ['format' => 'A4']
        );
    }

    /**
     * Liefert die Gemeinde-IDs im Zugriffsbereich des angemeldeten Kontos.
     *
     * @return list<int|string>|null Gemeinde-IDs oder null für Administrator:innen.
     */
    private function accessibleCityIds(): ?array
    {
        $user = $this->authenticatedUser();
        if ($user->isAdmin) {
            return null;
        }
        $ids = [];
        foreach ($user->cities as $city) {
            $id = $city->getKey();
            if (is_int($id) || is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
