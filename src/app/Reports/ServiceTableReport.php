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

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryVisibility;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\MinistryService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpWord\Shared\Converter;

/**
 * Class ServiceTableReport
 */
class ServiceTableReport extends AbstractExcelDocumentReport
{
    public const FILE_TITLE = 'Jahresplan';

    public const FILE_SIGNATURE = '50.0';

    /**
     * @var string
     */
    public $title = 'Jahresplan der Gottesdienste';

    /**
     * @var string
     */
    public $description = 'Große Exceltabelle mit Übersicht zu Gottesdiensten, liturgischen Farben, Opfern, ...';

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
        $locations = Location::inCities($cities->pluck('id'))->get();
        $ministries = MinistryService::selectList();

        return Inertia::render('Report/ServiceTable/Setup', compact('cities', 'locations', 'ministries'));
    }

    /**
     * Verschiebt einen Spaltenbuchstaben, wenn mehrere Gemeinden dargestellt werden.
     *
     * @param  string  $col  Spaltenbuchstabe, zum Beispiel "A"
     * @param  Collection<int, City>  $cities  Dargestellte Gemeinden
     * @return string Verschobener Spaltenbuchstabe
     */
    private function columnAddress(string $col, Collection $cities): string
    {
        if ((count($cities) > 1) && ($col != 'A')) {
            $col = chr(ord($col) + 1);
        }

        return $col;
    }

    /**
     * Baut eine Zelladresse aus Spaltenbuchstabe und Zeilennummer.
     *
     * @param  string  $col  Spaltenbuchstabe, zum Beispiel "A"
     * @param  int  $row  Zeilennummer
     * @param  Collection<int, City>  $cities  Dargestellte Gemeinden
     * @return string Zelladresse, zum Beispiel "A12"
     */
    private function cellAddress(string $col, int $row, Collection $cities): string
    {
        return $this->columnAddress($col, $cities).$row;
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
                'year' => 'required|integer',
                'ministries' => 'nullable',
                'ministries.*' => 'nullable|string',
                'name_format' => 'required|int|in:1,2,3',
            ]
        );
        /** @var array{year: int, cities: array<int, int>, locations?: array<int, int>|null, ministries?: array<int, string>|null, name_format: int} $data */
        $locationIds = [];
        foreach ($data['locations'] ?? [] as $locationId) {
            if (is_int($locationId) || is_string($locationId)) {
                $locationIds[] = $locationId;
            }
        }
        $serviceList = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::parse($data['year'].'-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse(($data['year'] + 1).'-01-01 00:00:00', 'UTC'),
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $data['cities'])),
                locationIds: $locationIds === [] ? null : $locationIds,
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            displayableAt: CarbonImmutable::now(),
        )->groupBy('key_date');

        $cities = City::whereIn('id', $data['cities'])->get();
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(', ');

        $ministries = $data['ministries'] ?? [];
        $nameFormat = $data['name_format'] ?? User::NAME_FORMAT_DEFAULT;

        $columns = (count($cities) > 1) ? [
            'A' => 12.73046875,
            'B' => 12.73046875,
            'C' => 15,
            'D' => 18,
            'E' => 5.86328125,
            'F' => 9.265625,
            'G' => 12,
            'H' => 11,
            'I' => 3.86328125,
            'J' => 10.5,
            'K' => 10.73046875,
            'L' => 13.8,
            'M' => 16.7,
            'N' => 10.1328125,
            'O' => 14,
            'P' => 10.73046875,
        ] : [
            'A' => 12.73046875,
            'B' => 15,
            'C' => 18,
            'D' => 5.86328125,
            'E' => 9.265625,
            'F' => 12,
            'G' => 11,
            'H' => 3.86328125,
            'I' => 10.5,
            'J' => 10.73046875,
            'K' => 20,
            'L' => 22.73046875,
            'M' => 10.1328125,
            'N' => 14,
            'O' => 10.73046875,
        ];

        $colors = [
            'white' => 'ffffffff',
            'green' => 'ff00da05',
            'purple' => 'ffdb05ff',
            'black' => 'ff808080',
            'red' => 'ffff0000',
        ];

        $headers = [
            'Datum',
            "Sonn-/Festtag\nFarbe",
            'Anmerkung zum Gottesdienst',
            "Uhr-\nzeit",
            'Kirche/Ort',
            'Predigt',
            'Orgel',
            'AM',
            'Mesner',
            '',
            "Opfer-\nbestimmung",
            'Anmerkungen zum Opfer',
            "Opfer-\nbetrag",
            "Weiter-\nleitung",
        ];

        if (count($cities) > 1) {
            array_splice($headers, 1, 0, 'Ort');
        }

        $lastColumn = $this->columnAddress(chr(78 + count($ministries)), $cities);
        $colCtr = 0;
        foreach ($ministries as $ministry) {
            $colCtr++;
            $col = chr(78 + $colCtr);
            $columns[$col] = 10.73046875;
        }

        $this->spreadsheet->getDefaultStyle()
            ->getFont()
            ->setName('Arial')
            ->setSize(8);
        $this->spreadsheet->setActiveSheetIndex(0);
        $sheet = $this->spreadsheet->getActiveSheet();

        // page layout
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setRowsToRepeatAtTopByStartAndEnd(3, 4);
        $sheet->getPageMargins()
            ->setTop(Converter::cmToInch(1.5))
            ->setBottom(Converter::cmToInch(1))
            ->setHeader(Converter::cmToInch(0.8))
            ->setLeft(Converter::cmToInch(1))
            ->setRight(Converter::cmToInch(1))
            ->setFooter(0);
        $sheet->getHeaderFooter()
            ->setOddHeader(
                '&LEvangelische Kirchengemeinde'.(count($cities) > 1 ? 'n ' : ' ').$cityNames.'&RPlan für Gottesdienste '.$data['year'].' - Blatt &P von &N'
            )
            ->setEvenHeader(
                '&LEvangelische Kirchengemeinde'.(count($cities) > 1 ? 'n ' : ' ').$cityNames.'&RPlan für Gottesdienste '.$data['year'].' - Blatt &P von &N'
            )
            ->setOddFooter('&CAusdruck vom &D, &T')
            ->setEvenFooter('&CAusdruck vom &D, &T');

        // column width
        foreach ($columns as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }

        // title row
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->getRowDimension(1)->setRowHeight(21);
        $style = $sheet->setCellValue(
            'A1',
            SpreadsheetFormulaSanitizer::escapeFormulaInCell('Plan für Gottesdienste - Liturgischer Kalender für das Jahr '.$data['year'])
        )
            ->getStyle('A1');
        $style->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('ff0066');
        $style->getFont()->setBold(true);
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        // header row
        $sheet->getRowDimension(3)->setRowHeight(21);
        $sheet->getRowDimension(4)->setRowHeight(21);

        $colors = [
            'white' => 'ffffffff',
            'green' => 'ff00da05',
            'purple' => 'ffdb05ff',
            'black' => 'ff808080',
            'red' => 'ffff0000',
        ];

        $headers = [
            'Datum',
            "Sonn-/Festtag\nFarbe",
            'Anmerkung zum Gottesdienst',
            "Uhr-\nzeit",
            'Kirche/Ort',
            'Predigt',
            'Orgel',
            'AM',
            'Mesner',
            '',
            "Opfer-\nbestimmung",
            'Anmerkungen zum Opfer',
            "Opfer-\nbetrag",
            "Weiter-\nleitung",
        ];

        if (count($cities) > 1) {
            array_splice($headers, 1, 0, 'Ort');
        }

        foreach ($ministries as $ministry) {
            $headers[] = $ministry;
        }

        foreach ($headers as $index => $header) {
            $column = chr(65 + $index);
            if ($header != '') {
                $sheet->mergeCells("{$column}3:{$column}4")->setCellValue("{$column}3", SpreadsheetFormulaSanitizer::escapeFormulaInCell($header));
                $maxRow = 3;
            } else {
                $maxRow = 4;
                $sheet->setCellValue($this->cellAddress('J', 3, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell('1. Opferzähler'));
                $sheet->setCellValue($this->cellAddress('J', 4, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell('2. Opferzähler'));
            }
            for ($row = 3; $row <= $maxRow; $row++) {
                $style = $sheet->getStyle("{$column}{$row}");
                if ($column == $this->columnAddress('C', $cities)) {
                    $fontSize = 9;
                } elseif ($column == $this->columnAddress('J', $cities)) {
                    $fontSize = 6;
                } elseif (in_array($column, [$this->columnAddress('H', $cities), $this->columnAddress('J', $cities)], true)) {
                    $fontSize = 8;
                } else {
                    $fontSize = 10;
                }
                $style->getFont()->setBold(true)->setSize($fontSize);
                $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
                $style->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB(
                    'ff000000'
                );
            }
            $sheet->getStyle("{$column}3:{$column}4")->getBorders()->getOutline()->setBorderStyle(
                Border::BORDER_THIN
            )->getColor()->setARGB('ff000000');
        }

        // content rows

        $fontSizes = [
            6 => [
                $this->columnAddress($this->columnAddress('E', $cities), $cities),
                $this->columnAddress('L', $cities),
            ],
            7 => [
                $this->columnAddress('D', $cities),
                $this->columnAddress('G', $cities),
                $this->columnAddress('I', $cities),
            ],
            8 => [
                $this->columnAddress('A', $cities),
                $this->columnAddress('B', $cities),
                $this->columnAddress('C', $cities),
                $this->columnAddress('F', $cities),
                $this->columnAddress('H', $cities),
                $this->columnAddress('J', $cities),
                $this->columnAddress('K', $cities),
                $this->columnAddress('M', $cities),
                $this->columnAddress('N', $cities),
            ],
        ];

        $colCtr = 0;
        foreach ($ministries as $ministry) {
            $colCtr++;
            $col = chr(78 + $colCtr);
            $fontSizes[8][] = $col;
        }

        $row = 3;
        foreach ($serviceList as $services) {
            foreach ($services as $service) {
                /** @var array{Bezeichnung?: string, 'CSS-Farbe'?: string} $liturgy */
                $liturgy = $service->liturgicalInfo;

                $row += 2;
                $row2 = $row + 1;

                if (($row2 - 2) % 46 == 0) {
                    $sheet->setBreak("A{$row2}", Worksheet::BREAK_ROW);
                }

                foreach (array_keys($headers) as $index) {
                    $column = chr(65 + $index);
                    if ($column != $this->columnAddress('J', $cities)) {
                        $sheet->mergeCells("{$column}{$row}:{$column}{$row2}");
                        $maxRow = $row;
                    } else {
                        $maxRow = $row2;
                    }
                    for ($thisRow = $row; $thisRow <= $maxRow; $thisRow++) {
                        $style = $sheet->getStyle("{$column}{$thisRow}");
                        for ($i = 6; $i <= 8; $i++) {
                            if (in_array($column, $fontSizes[$i], true)) {
                                $fontSize = $i;
                            }
                        }
                        $style->getFont()->setSize($fontSize);
                        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
                        $style->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN)->getColor()->setARGB(
                            'ff000000'
                        );
                    }
                    $sheet->getStyle("{$column}{$row}:{$column}{$row2}")->getBorders()->getOutline()->setBorderStyle(
                        Border::BORDER_THIN
                    )->getColor()->setARGB('ff000000');
                }

                $richtext = new RichText;
                $textrun = $richtext->createTextRun($service->trueDate()->isoFormat('dddd, '));
                $font = $textrun->getFont();
                if ($font === null) {
                    throw new \LogicException('Die Schriftart für die Tabellenzelle konnte nicht geladen werden.');
                }
                $font->setName('Arial')->setSize(8)->setBold(true);
                $richtext->createText("\n".$service->trueDate()->format('d.m.Y'));
                $sheet->getCell($this->cellAddress('A', $row, $cities))->setValue($richtext);
                if (count($cities) > 1) {
                    $sheet->setCellValue("B{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->city->name ?? ''));
                }
                $sheet->setCellValue($this->cellAddress('B', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($liturgy['Bezeichnung'] ?? ''));
                $sheet->setCellValue($this->cellAddress('C', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->descriptionText()));
                $sheet->setCellValue($this->cellAddress('D', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->timeText(false)));
                $sheet->setCellValue($this->cellAddress('E', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->locationText()));
                $sheet->setCellValue(
                    $this->cellAddress('F', $row, $cities),
                    SpreadsheetFormulaSanitizer::escapeFormulaInCell($this->peopleListFormatted($service->participantsByCategory('P'), $nameFormat))
                );
                $sheet->setCellValue(
                    $this->cellAddress('G', $row, $cities),
                    SpreadsheetFormulaSanitizer::escapeFormulaInCell($this->peopleListFormatted($service->participantsByCategory('O'), $nameFormat))
                );
                $sheet->setCellValue($this->cellAddress('H', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->eucharist === true ? 'X' : ''));
                $sheet->setCellValue(
                    $this->cellAddress('I', $row, $cities),
                    SpreadsheetFormulaSanitizer::escapeFormulaInCell($this->peopleListFormatted($service->participantsByCategory('A'), $nameFormat))
                );
                $sheet->setCellValue($this->cellAddress('J', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->offerings_counter1));
                $sheet->setCellValue($this->cellAddress('A', $row2, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->offerings_counter2));
                $sheet->setCellValue($this->cellAddress('K', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->offeringText()));
                $sheet->setCellValue($this->cellAddress('L', $row, $cities), SpreadsheetFormulaSanitizer::escapeFormulaInCell($service->offeringDescription()));

                $colCtr = 0;
                foreach ($ministries as $ministry) {
                    $colCtr++;
                    $col = chr((count($cities) > 1 ? 79 : 78) + $colCtr);
                    $sheet->setCellValue(
                        "{$col}{$row}",
                        SpreadsheetFormulaSanitizer::escapeFormulaInCell($this->peopleListFormatted($service->participantsByCategory($ministry), $nameFormat))
                    );
                }

                if ($service->hasDescription('Konfirmation') || $service->hasDescription('Konfirmandenabendmahl')) {
                    $liturgy['CSS-Farbe'] = 'red';
                }
                $sheet->getStyle($this->cellAddress('B', $row, $cities))->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB($colors[$liturgy['CSS-Farbe'] ?? 'white'] ?? 'ffffffff');

                if (! is_object($service->location)) {
                    $sheet->getStyle($this->cellAddress('E', $row, $cities))->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('ffffff00');
                }

                if ($service->hasDescription('gottesdienst im grünen')) {
                    $sheet->getStyle($this->cellAddress('C', $row, $cities))->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('ff92d050');
                    $sheet->getStyle($this->cellAddress('E', $row, $cities))->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('ff92d050');
                }

                if ($service->offering_type === 'PO') {
                    $sheet->getStyle($this->cellAddress('K', $row, $cities))->getFont()->getColor()->setARGB(
                        'ffff0000'
                    );
                }
                if ($service->offering_type === 'eO') {
                    $sheet->getStyle($this->cellAddress('K', $row, $cities))->getFont()->getColor()->setARGB(
                        'ff838dd5'
                    );
                }

                if ($service->offeringDescription() !== '') {
                    $sheet->getStyle($this->cellAddress('L', $row, $cities))->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setARGB('ffffc000');
                }
            }
        }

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
