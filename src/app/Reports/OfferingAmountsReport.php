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
use App\Models\Location;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/**
 * Class OfferingAmountsReport
 */
class OfferingAmountsReport extends AbstractExcelDocumentReport
{
    public const FILE_SIGNATURE = '77';

    public const FILE_TITLE = 'Opfersummen';

    /**
     * @var string
     */
    public $title = 'Übersicht der eingenommenen Opfer';

    /**
     * @var string
     */
    public $description = 'Tabelle der Opferbeiträge nach Kategorien';

    /**
     * @var string
     */
    public $group = 'Opfer';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;
        $locations = Location::inCities($cities->pluck('id'))->get();

        return Inertia::render('Report/OfferingAmounts/Setup', compact('cities', 'locations'));
    }

    /**
     * @return string|void
     *
     * @throws Exception
     */
    public function render(Request $request)
    {
        $data = $request->validate(
            [
                'cities.*' => 'required|integer|exists:cities,id',
                'locations' => 'nullable|array',
                'locations.*' => 'nullable|integer|exists:locations,id',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );
        /** @var array{cities: array<int, int>, locations?: array<int, int>|null, start: string, end: string} $data */
        $cities = City::whereIn('id', $data['cities'])->get();

        $locationIds = [];
        foreach ($data['locations'] ?? [] as $locationId) {
            if (is_int($locationId) || is_string($locationId)) {
                $locationIds[] = $locationId;
            }
        }
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance(Carbon::parse($data['start']))->startOfDay()->utc(),
                end: CarbonImmutable::instance(Carbon::parse($data['end']))->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $data['cities'])),
                locationIds: $locationIds === [] ? null : $locationIds,
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );

        $offerings = [];
        foreach ($services as $service) {
            $offeringGoal = $service->offeringGoal();
            if ($offeringGoal != '') {
                if (! isset($offerings[$offeringGoal])) {
                    $offerings[$offeringGoal] = ['ct' => 0, 'amount' => 0, 'done' => 0];
                }
                $offerings[$offeringGoal]['ct']++;
                $x = trim(strtr((string) $service->offering_amount, [',' => '.', '€' => '']));
                if (is_numeric($x)) {
                    $offerings[$offeringGoal]['amount'] += (float) $x;
                }
                if ($service->trueDate() <= Carbon::now()) {
                    $offerings[$offeringGoal]['done']++;
                }
            }
        }

        Settings::setLocale('de');
        setlocale(LC_ALL, 'en_US.utf8');
        $this->spreadsheet->getDefaultStyle()
            ->getFont()
            ->setName('Arial')
            ->setSize(8);
        $this->spreadsheet->setActiveSheetIndex(0);
        $sheet = $this->spreadsheet->getActiveSheet();

        // column width
        for ($i = 65; $i <= 76; $i++) {
            $sheet->getColumnDimension(chr($i))->setWidth(20);
        }
        // title row

        $headers = [
            'Opferzweck',
            'Geplante Opfer',
            'Gesammelte Opfer',
            'Summe',
        ];

        foreach ($headers as $index => $header) {
            $column = chr(65 + $index);
            $sheet->setCellValue("{$column}1", SpreadsheetFormulaSanitizer::escapeFormulaInCell($header));
            $sheet->getStyle("{$column}1")->getFont()->setBold(true);
        }

        $sheet->getColumnDimensionByColumn(1)->setAutoSize(false);
        $sheet->getColumnDimensionByColumn(1)->setWidth(50);

        // content rows

        $row = 1;
        foreach ($offerings as $category => $data2) {
            $row++;
            $sheet->setCellValue("A{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($category));
            $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($data2['ct']));
            $sheet->setCellValue("C{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($data2['done']));
            $sheet->setCellValueExplicit(
                "D{$row}",
                (float) str_replace(',', '.', (string) $data2['amount']),
                DataType::TYPE_NUMERIC
            );
            // $sheet->setCellValue("D{$row}", );
            $sheet->getStyle("D{$row}")->getNumberFormat()->setFormatCode('#,##0.00_-€');
            $sheet->getStyle("D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        }

        // output
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(', ');

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityNames,
                'xlsx',
                static::FILE_SIGNATURE,
                [$data['start'], $data['end']])

        );
    }
}
