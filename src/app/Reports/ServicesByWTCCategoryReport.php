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

use App\Models\People\Participant;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\NameService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Erstellt eine AZE-Statistik als Excel-Arbeitsmappe.
 *
 * Der Bericht listet Gottesdienste hauptamtlicher Mitarbeitender für einen
 * Zeitraum auf und ordnet sie den Kategorien der kirchlichen
 * Verwaltungsstatistik zu. Die Einstiegsseite liefert Kirchengemeinden und
 * auswählbare Personen.
 */
class ServicesByWTCCategoryReport extends AbstractExcelDocumentReport
{
    public const FILE_TITLE = 'AZE-Statistik';

    public const FILE_SIGNATURE = '39.4';

    /**
     * @var string
     */
    public $group = 'Personal';

    protected $inertia = true;

    public $title = 'Gottesdienste nach AZE-Kategorie';

    public $description = 'Gottesdienste von hauptamtlichen Mitarbeitern in einem bestimmten Zeitraum mit AZE-Kategorie';

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;
        $people = User::visibleFor($this->authenticatedUser())->get();

        return Inertia::render('Report/ServicesByWTCCategory/Setup', compact('cities', 'people'));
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
                'people.*' => 'required|integer|exists:users,id',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );
        /** @var array{cities: array<int, int>, people: array<int, int>, start: string, end: string} $data */
        $start = $this->requireParsedDate(Carbon::createFromFormat('d.m.Y', $data['start'], 'Europe/Berlin'))->setTime(0, 0, 0);
        $end = $this->requireParsedDate(Carbon::createFromFormat('d.m.Y', $data['end'], 'Europe/Berlin'))->setTime(23, 59, 59);

        $cities = City::whereIn('id', $data['cities'])->get();
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(', ');

        $records = [];
        foreach ($data['people'] as $userId) {
            $user = User::findOrFail((int) $userId);
            $record = ['user' => $user, 'categories' => []];

            // get all the user's services for a year
            $serviceIds = Service::select('services.id')
                ->startingFrom($start)
                ->endingAt($end)
                ->inCities($data['cities'])
                ->userParticipates($user)
                ->pluck('id');

            $ptcCategories = Participant::where('user_id', $user->id)
                ->whereIn('service_id', $serviceIds)
                ->pluck('category')
                ->unique();

            foreach ($ptcCategories as $ptcCategory) {
                /** @var string $ptcCategory */
                $record['categories'][$ptcCategory] = [
                    'HG' => Service::whereIn('services.id', $serviceIds)
                        ->userParticipates($user, $ptcCategory)
                        ->where('wtc_category', 'HG')
                        ->count(),
                    'WG' => Service::whereIn('services.id', $serviceIds)
                        ->userParticipates($user, $ptcCategory)
                        ->where('wtc_category', 'WG')
                        ->count(),
                    'ohne' => Service::whereIn('services.id', $serviceIds)
                        ->userParticipates($user, $ptcCategory)
                        ->whereNull('wtc_category')
                        ->count(),
                ];
            }
            $records[] = $record;
        }

        Settings::setLocale('de');
        setlocale(LC_ALL, 'en_US.utf8');
        $this->spreadsheet->getDefaultStyle()
            ->getFont()
            ->setName('Arial')
            ->setSize(8);
        $this->spreadsheet->setActiveSheetIndex(0);
        $sheet = $this->spreadsheet->getActiveSheet();

        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);

        $conditionalPositive = new Conditional;
        $conditionalPositive->setConditionType(Conditional::CONDITION_CELLIS);
        $conditionalPositive->setOperatorType(Conditional::OPERATOR_GREATERTHANOREQUAL);
        $conditionalPositive->addCondition(0);
        $conditionalPositive->getStyle()->getFont()->getColor()->setARGB(Color::COLOR_DARKGREEN);
        $conditionalPositive->getStyle()->getFill()->setFillType(Fill::FILL_SOLID);
        $conditionalPositive->getStyle()->getFill()->getStartColor()->setARGB(Color::COLOR_GREEN);

        $conditionalNegative = new Conditional;
        $conditionalNegative->setConditionType(Conditional::CONDITION_CELLIS);
        $conditionalNegative->setOperatorType(Conditional::OPERATOR_LESSTHAN);
        $conditionalNegative->addCondition(0);
        $conditionalNegative->getStyle()->getFont()->getColor()->setARGB(Color::COLOR_RED);
        $conditionalNegative->getStyle()->getFill()->setFillType(Fill::FILL_SOLID);
        $conditionalNegative->getStyle()->getFill()->getStartColor()->setARGB(Color::COLOR_RED);

        $headers = [
            'Person',
            'Tätig als',
            'Hauptgd.',
            'Sonst.',
            'Ohne',
            'Summe',
            'Hauptgd.',
            'Sonst.',
            'Ohne',
            'Summe',
            'Hauptgd.',
            'Sonst.',
            'Ohne',
            'Summe',
        ];

        $sheet->setCellValue('A1', SpreadsheetFormulaSanitizer::escapeFormulaInCell('AZE-Statistik vom '.$start->format('d.m.Y').' bis '.$end->format('d.m.Y')));
        $sheet->getStyle('A1')->getFont()->setBold(true);
        $sheet->getStyle('A1')->getFont()->setSize(16);

        foreach ($headers as $index => $header) {
            $column = chr(65 + $index);
            $sheet->setCellValue("{$column}4", SpreadsheetFormulaSanitizer::escapeFormulaInCell($header));
            $sheet->getStyle("{$column}4")->getFont()->setBold(true);
        }
        $sheet->setCellValue('C3', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Geleistet'));
        $sheet->getStyle('C3')->getFont()->setBold(true);
        $sheet->setCellValue('G3', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Laut AZE'));
        $sheet->getStyle('G3')->getFont()->setBold(true);
        $sheet->setCellValue('K3', SpreadsheetFormulaSanitizer::escapeFormulaInCell('Saldo'));
        $sheet->getStyle('K3')->getFont()->setBold(true);

        $sheet->getColumnDimensionByColumn(1)->setAutoSize(false);
        $sheet->getColumnDimensionByColumn(1)->setWidth(40);
        for ($i = 2; $i <= 14; $i++) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        $rowCtr = 5;
        foreach ($records as $record) {
            $sheet->setCellValue("A{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell(NameService::fromUser($record['user'])->format(NameService::LAST_COMMA_FIRST)));
            $sheet->getStyle("A{$rowCtr}")->getFont()->setBold(true);
            foreach ($record['categories'] as $key => $categoryData) {
                $title = $key;
                if ($title == 'P') {
                    $title = config('labels.pastor');
                }
                if ($title == 'O') {
                    $title = config('labels.organist');
                }
                if ($title == 'M') {
                    $title = config('labels.sacristan');
                }
                if ($title == 'A') {
                    $title = 'Sonstige';
                }
                $sheet->setCellValue("B{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($title));
                $sheet->setCellValue("C{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($categoryData['HG']));
                $sheet->setCellValue("D{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($categoryData['WG']));
                $sheet->setCellValue("E{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($categoryData['ohne']));
                // Die folgenden Zellen sind bewusst berechnete Formeln, kein nutzerseitiger Freitext.
                $sheet->setCellValue("F{$rowCtr}", "=SUM(C{$rowCtr}:E{$rowCtr})");
                $sheet->setCellValue("G{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell(0));
                $sheet->setCellValue("H{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell(0));
                $sheet->setCellValue("I{$rowCtr}", SpreadsheetFormulaSanitizer::escapeFormulaInCell(0));
                $sheet->setCellValue("J{$rowCtr}", "=SUM(G{$rowCtr}:I{$rowCtr})");
                $sheet->setCellValue("K{$rowCtr}", "=(C{$rowCtr}-G{$rowCtr})");
                $sheet->setCellValue("L{$rowCtr}", "=(D{$rowCtr}-H{$rowCtr})");
                $sheet->setCellValue("M{$rowCtr}", "=(E{$rowCtr}-I{$rowCtr})");
                $sheet->setCellValue("N{$rowCtr}", "=SUM(K{$rowCtr}:M{$rowCtr})");
                $sheet->getStyle("K{$rowCtr}")->getNumberFormat()->setFormatCode('+0;-0');
                $sheet->getStyle("L{$rowCtr}")->getNumberFormat()->setFormatCode('+0;-0');
                $sheet->getStyle("M{$rowCtr}")->getNumberFormat()->setFormatCode('+0;-0');
                $sheet->getStyle("N{$rowCtr}")->getNumberFormat()->setFormatCode('+0;-0');

                $sheet->getStyle("K{$rowCtr}:N{$rowCtr}")->setConditionalStyles([$conditionalNegative, $conditionalPositive]);
                $rowCtr++;
            }
            if (count($record['categories']) === 0) {
                $rowCtr++;
            }
        }

        // output
        $filename = 'AZE-Statistik von '.Carbon::parse($start)->format('Y-m-d').' bis '.Carbon::parse($end)->format(
            'Y-m-d'
        ).' -- '.$cityNames;

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityNames,
                'xlsx',
                static::FILE_SIGNATURE,
                [$start, $end]),
        );

    }
}
