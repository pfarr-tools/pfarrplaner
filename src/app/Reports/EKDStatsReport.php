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
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\LiturgyService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpWord\Shared\Converter;

/**
 * Class ServiceTableReport
 */
class EKDStatsReport extends AbstractExcelDocumentReport
{
    public const FILE_TITLE = 'EKD Statistik';

    public const FILE_SIGNATURE = '50.0';

    /**
     * @var string
     */
    public $title = 'EKD Statistik';

    /**
     * @var string
     */
    public $description = 'Gottesdienste für EKD Statistik';

    /**
     * @var string
     */
    public $group = 'Listen';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;

        return Inertia::render('Report/EKDStats/Setup', compact('cities'));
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
                'year' => 'required|integer',
            ]
        );
        /** @var array{year: int, cities: array<int, int>} $data */
        Carbon::setLocale('de');

        $yearStart = CarbonImmutable::parse($data['year'].'-01-01 00:00:00', 'UTC');
        $yearEnd = CarbonImmutable::parse(($data['year'] + 1).'-01-01 00:00:00', 'UTC');
        $eligible = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: $yearStart,
                end: $yearEnd,
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $data['cities'])),
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static fn (Service $service): bool => $service->event_class === 'service'
                && $service->funerals->isEmpty()
                && $service->weddings->isEmpty(),
        );

        $dates = $eligible
            ->map(static fn (Service $service): string => $service->date?->format('Y-m-d') ?? '')
            ->filter(static fn (string $date): bool => $date !== '')
            ->unique()
            ->sort()
            ->values();
        $sundays = [];
        $weekdays = [];
        foreach ($dates as $date) {
            $liturgyInfo = LiturgyService::getLiturgyInfoByDate($date);
            if (Carbon::parse($date)->isSunday()
                || (is_array($liturgyInfo) && count($liturgyInfo) > 0)) {
                $sundays[] = $date;
            } else {
                $weekdays[] = $date;
            }
        }
        $withPastors = $eligible->filter(
            static fn (Service $service): bool => $service->pastors->isNotEmpty(),
        );
        $sundayServices = $withPastors->filter(
            static fn (Service $service): bool => in_array($service->date?->format('Y-m-d'), $sundays, true),
        );
        $weekdayServiceList = $withPastors->filter(
            static fn (Service $service): bool => in_array($service->date?->format('Y-m-d'), $weekdays, true),
        );
        $ctSundays = $sundayServices->count();
        $ctWeekdays = $weekdayServiceList->count();
        $weekdayServices = $weekdayServiceList->groupBy(function (Service $service): string {
            $location = $service->locationTextWithCity;

            return is_scalar($location) ? (string) $location : '';
        });

        $christmasEve = sprintf('%d-12-24', $data['year']);
        $ctChristmasEve = $eligible->filter(
            static fn (Service $service): bool => $service->date?->format('Y-m-d') === $christmasEve,
        )->count();
        $ctOnline = $withPastors->filter(
            static fn (Service $service): bool => (string) ($service->youtube_url ?? '') !== '',
        )->count();
        $ctEucharist = $withPastors->filter(
            static fn (Service $service): bool => (bool) $service->eucharist,
        )->count();

        $cities = City::whereIn('id', $data['cities'])->get();

        $columns = [
            'A' => 35,
            'B' => 5,
            'C' => 12,
            'D' => 18,
        ];

        $this->spreadsheet->getDefaultStyle()
            ->getFont()
            ->setName('Arial')
            ->setSize(10);
        $this->spreadsheet->setActiveSheetIndex(0);
        $sheet = $this->spreadsheet->getActiveSheet();

        // page layout
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_PORTRAIT)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1);
        $sheet->getPageMargins()
            ->setTop(Converter::cmToInch(1))
            ->setBottom(Converter::cmToInch(1))
            ->setLeft(Converter::cmToInch(.7))
            ->setRight(Converter::cmToInch(.7));

        // column width
        foreach ($columns as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        // content rows
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
        $sheet->setCellValue('A1', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Statistikdaten für '.$data['year']));

        $sheet->getStyle('A3')->getFont()->setBold(true);
        $sheet->setCellValue('A3', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Gottesdienste an Sonn- und Feiertagen'));
        $sheet->setCellValue('B3', SpreadsheetFormulaSanitizer::escapeFormulaInCell($ctSundays));

        $sheet->getStyle('A4')->getFont()->setBold(true);
        $sheet->setCellValue('A4', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Gottesdienste an Werktagen'));
        $sheet->setCellValue('B4', SpreadsheetFormulaSanitizer::escapeFormulaInCell($ctWeekdays));

        $row = 6;
        foreach ($weekdayServices as $location => $services) {
            $sheet->setCellValue('A'.$row, SpreadsheetFormulaSanitizer::escapeFormulaInCell('--> '.$location));
            $sheet->setCellValue('B'.$row, SpreadsheetFormulaSanitizer::escapeFormulaInCell(count($services)));
            $row++;

            /** @var Service $service */
            foreach ($services as $service) {
                $sheet->getStyle('C'.$row)->getFont()->setSize(8);
                $sheet->setCellValue('C'.$row, SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->trueDate()->setTimezone('Europe/Berlin')->format('d.m.Y H:i')));
                $sheet->getStyle('D'.$row)->getFont()->setSize(8);
                $sheet->setCellValue('D'.$row, SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->titleText(false)));
                $row++;
            }

            $row++;
        }

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->setCellValue("A{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell('Gottesdienste am 24.12.'));
        $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($ctChristmasEve));
        $row += 2;

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->setCellValue("A{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell('Zusätzlich online verfügbare Gottesdienste'));
        $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($ctOnline));
        $row += 2;

        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $sheet->setCellValue("A{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell('Abendmahlsgottesdienste'));
        $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($ctEucharist));
        $row += 2;

        // output
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(', ');

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityNames,
                'xlsx',
                static::FILE_SIGNATURE,
                $data['year'].'-01-01', false, null, 'Y')
        );
    }

    /**
     * Formatiert eine Liste von Personen als kommaseparierten Text.
     *
     * @param  Collection<int, User>  $people  Zu formatierende Personen
     * @param  int  $format  Namensformat, einer der User::NAME_FORMAT_*-Werte
     * @return string Namen der Personen, kommasepariert
     */
    protected function peopleListFormatted(Collection $people, int $format): string
    {
        $recs = [];
        foreach ($people as $person) {
            $recs[] = $person->formattedName($format);
        }

        return implode(', ', $recs);
    }
}
