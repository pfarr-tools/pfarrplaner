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

use App\Models\Places\City;
use App\Models\Rites\Funeral;
use App\Services\FileNameService;
use App\Services\LiturgyService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\Carbon;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;

/**
 * Class FuneralsRelativesReport
 */
class FuneralsRelativesReport extends AbstractExcelDocumentReport
{
    public const FILE_SIGNATURE = '51.6';

    public const FILE_TITLE = 'Beerdigungen';

    /**
     * @var string
     */
    public $title = 'Liste der Angehörigen';

    /**
     * @var string
     */
    public $description = 'Adressliste von Angehörigen für die Beerdigungen eines Jahres';

    /**
     * @var string
     */
    public $group = 'Kasualien';

    protected $inertia = true;

    /**
     * @return Application|Factory|View|Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;
        $start = (LiturgyService::getPropriumDateByCode(now()->year, '1ADV') ?? now())->subDays(6);

        return Inertia::render('Report/FuneralsRelatives/Setup', compact('start', 'cities'));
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
                'city' => 'required|int|exists:cities,id',
                'start' => 'required|date',
            ]
        );
        /** @var array{city: int|string, start: string} $data */
        $start = Carbon::parse($data['start'], 'Europe/Berlin')->setTime(0, 0, 0);
        $city = City::findOrFail((int) $data['city']);

        $funerals = Funeral::with('service')
            ->whereHas(
                'service',
                function (Builder $query) use ($city, $start) {
                    $query->where('city_id', $city->id)
                        ->startingFrom($start);
                }
            )
            ->get();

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
            'Datum',
            'Verstorben_Name',
            'Verstorben_Adresse',
            'Verstorben_PLZ',
            'Verstorben_Ort',
            'Predigttext',
            'Pfarrer',
            'Friedhof',
            'Hinterblieben_Name',
            'Hinterblieben_Adresse',
            'Hinterblieben_PLZ',
            'Hinterblieben_Ort',
        ];

        foreach ($headers as $index => $header) {
            $column = chr(65 + $index);
            $sheet->setCellValue("{$column}1", SpreadsheetFormulaSanitizer::escapeFormulaInCell($header));
            $sheet->getStyle("{$column}1")->getFont()->setBold(true);
        }

        // content rows

        $row = 1;
        foreach ($funerals as $funeral) {
            $service = $funeral->service;
            if ($service === null) {
                continue;
            }
            $row++;
            $sheet->setCellValue("A{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->trueDate()->format('d.m.Y')));
            $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->buried_name));
            $sheet->setCellValue("C{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->buried_address));
            $sheet->setCellValue("D{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->buried_zip));
            $sheet->setCellValue("E{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->buried_city));
            $sheet->setCellValue("F{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->text));
            $sheet->setCellValue("G{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->participantsText('P')));
            $sheet->setCellValue("H{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->locationText()));
            $sheet->setCellValue("I{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->relative_name));
            $sheet->setCellValue("J{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->relative_address));
            $sheet->setCellValue("K{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->relative_zip));
            $sheet->setCellValue("L{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($funeral->relative_city));
        }

        // output
        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.(is_string($city->name) ? $city->name : '').' ab '.$start->format('Y-m-d'),
                'xlsx',
                static::FILE_SIGNATURE,
                now())
        );

    }
}
