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
 */

namespace App\Reports;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\MinistryService;
use App\Support\SpreadsheetFormulaSanitizer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpSpreadsheet\Exception;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Class ServiceExcelTableReport
 */
class ServiceExcelTableReport extends AbstractExcelDocumentReport
{
    public const FILE_TITLE = 'Veranstaltungstabelle';

    public const FILE_SIGNATURE = '50.1';

    public const SETTINGS_KEY = 'report.service_excel_table';

    /**
     * @var string
     */
    public $title = 'Excel-Tabelle der Gottesdienste/Veranstaltungen';

    /**
     * @var string
     */
    public $description = 'Große Exceltabelle mit Gottesdiensten, Veranstaltungsdaten, Opfern und Diensten.';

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
        $user = $this->authenticatedUser();
        $cities = $user->cities;
        $locations = Location::inCities($cities->pluck('id'))->get();
        $ministries = MinistryService::selectList();
        $settings = $user->getSetting(self::SETTINGS_KEY, []);
        /** @var array{ministries?: array<int, string>|null, readable_headers?: int|string|null, services_only?: int|string|null} $settings */
        $savedMinistries = is_array($settings['ministries'] ?? null) ? $settings['ministries'] : [];
        $readableHeaders = (int) ($settings['readable_headers'] ?? 0);
        $servicesOnly = (int) ($settings['services_only'] ?? 1);
        $start = Carbon::now()->addMonth()->startOfMonth()->format('Y-m-d');
        $end = Carbon::now()->addMonths(2)->endOfMonth()->format('Y-m-d');

        return Inertia::render(
            'Report/ServiceExcelTable/Setup',
            compact(
                'cities',
                'locations',
                'ministries',
                'savedMinistries',
                'readableHeaders',
                'servicesOnly',
                'start',
                'end'
            )
        );
    }

    /**
     * @return mixed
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
                'ministries' => 'nullable|array',
                'ministries.*' => 'nullable|string',
                'readable_headers' => 'nullable|boolean',
                'services_only' => 'nullable|boolean',
            ]
        );
        /** @var array{cities: array<int, int>, locations?: array<int, int>|null, start: string, end: string, ministries?: array<int, string>|null, readable_headers?: bool|null, services_only?: bool|null} $data */
        $user = $this->authenticatedUser();
        $ministries = array_values(array_unique($data['ministries'] ?? []));
        $readableHeaders = (bool) ($data['readable_headers'] ?? false);
        $servicesOnly = (bool) ($data['services_only'] ?? true);
        $user->setSetting(
            self::SETTINGS_KEY,
            [
                'ministries' => $ministries,
                'readable_headers' => $readableHeaders ? 1 : 0,
                'services_only' => $servicesOnly ? 1 : 0,
            ]
        );

        $start = Carbon::parse($data['start'])->startOfDay();
        $end = Carbon::parse($data['end'])->endOfDay();
        $cities = City::whereIn('id', $data['cities'])->get();
        /** @var string $cityNames */
        $cityNames = $cities->pluck('name')->join(', ');

        $locationIds = [];
        foreach ($data['locations'] ?? [] as $locationId) {
            if (is_int($locationId) || is_string($locationId)) {
                $locationIds[] = $locationId;
            }
        }
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($start)->utc(),
                end: CarbonImmutable::instance($end)->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $data['cities'])),
                locationIds: $locationIds === [] ? null : $locationIds,
            ),
            app(CalendarAccessService::class)->forUser($user),
            filter: static fn (Service $service): bool => $servicesOnly
                ? $service->event_class === 'service'
                : true,
        );

        $columns = $this->buildColumns($ministries, $readableHeaders, $servicesOnly);
        $lastColumnIndex = count($columns);
        $lastColumnLetter = $this->columnLetter($lastColumnIndex);
        $dateColumnLetter = $this->columnLetter($this->findColumnIndex($columns, 'date'));
        $timeColumnLetter = $this->columnLetter($this->findColumnIndex($columns, 'time'));
        $amountColumnLetter = $this->columnLetter($this->findColumnIndex($columns, 'offering_amount'));

        $this->spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $this->spreadsheet->setActiveSheetIndex(0);
        $sheet = $this->spreadsheet->getActiveSheet();
        $sheet->setTitle('Gottesdienste');
        $sheet->freezePane('A2');

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 1);

        foreach ($columns as $index => $column) {
            $letter = $this->columnLetter($index + 1);
            $sheet->setCellValue("{$letter}1", SpreadsheetFormulaSanitizer::escapeFormulaInCell($column['label']));
            $sheet->getColumnDimension($letter)->setAutoSize(false);
            $sheet->getColumnDimension($letter)->setWidth($column['width']);
        }

        $sheet->getStyle("A1:{$lastColumnLetter}1")->applyFromArray(
            [
                'font' => ['bold' => true, 'size' => 10],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'wrapText' => true,
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFD9E2F3'],
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => 'FF000000'],
                    ],
                ],
            ]
        );
        $sheet->getRowDimension(1)->setRowHeight(32);

        $row = 2;
        foreach ($services as $service) {
            $localDate = $service->trueDate()->copy()->setTimezone('Europe/Berlin');
            $liturgy = $service->liturgicalInfo;

            foreach ($columns as $index => $column) {
                $letter = $this->columnLetter($index + 1);
                $value = $this->resolveColumnValue($service, $column['key'], $ministries, $localDate);
                $sheet->setCellValue("{$letter}{$row}", SpreadsheetFormulaSanitizer::escapeFormulaInCell($value));
            }

            $sheet->getStyle("A{$row}:{$lastColumnLetter}{$row}")->applyFromArray(
                [
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_TOP,
                        'wrapText' => true,
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFCCCCCC'],
                        ],
                    ],
                ]
            );

            $sheet->getStyle("{$dateColumnLetter}{$row}")->getNumberFormat()->setFormatCode('dd.mm.yyyy');
            $sheet->getStyle("{$timeColumnLetter}{$row}")->getNumberFormat()->setFormatCode('hh:mm');
            $sheet->getStyle("{$amountColumnLetter}{$row}")->getNumberFormat()->setFormatCode('#,##0.00');

            $sheet->getStyle("A{$row}")->getFill()->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setARGB($this->resolveLiturgicalColor($service, $liturgy));

            if (($row % 2) === 0) {
                $sheet->getStyle("A{$row}:{$lastColumnLetter}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFF8F8F8');
                $sheet->getStyle("A{$row}")->getFill()->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB($this->resolveLiturgicalColor($service, $liturgy));
            }

            $row++;
        }

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE.' '.$cityNames,
                'xlsx',
                static::FILE_SIGNATURE,
                [$data['start'], $data['end']]
            )
        );
    }

    /**
     * Build the spreadsheet column definitions for the selected ministries.
     *
     * @param  array<int, string>  $ministries  Ministry identifiers to include as extra columns.
     * @param  bool  $readableHeaders  Whether the human readable labels are used.
     * @param  bool  $servicesOnly  Whether only services instead of all event types are listed.
     * @return list<array{key: string, label: string, width: int}> Column definitions with key, label and width.
     */
    protected function buildColumns(array $ministries, bool $readableHeaders, bool $servicesOnly): array
    {
        $pastorLabel = MinistryService::title('P');
        $organistLabel = MinistryService::title('O');
        $sacristanLabel = MinistryService::title('M');

        $columns = [
            ['key' => 'liturgy', 'label' => $this->headerLabel('SonnFesttagFarbe', 'Sonn-/Festtag-Farbe', $readableHeaders), 'width' => 24],
            ['key' => 'date', 'label' => $this->headerLabel('Datum', 'Datum', $readableHeaders), 'width' => 12],
            ['key' => 'time', 'label' => $this->headerLabel('Zeit', 'Zeit', $readableHeaders), 'width' => 10],
            ['key' => 'hidden', 'label' => $this->headerLabel('NOe', 'NÖ', $readableHeaders), 'width' => 6],
            ['key' => 'baptism', 'label' => $this->headerLabel('TG', 'TG', $readableHeaders), 'width' => 6],
            ['key' => 'eucharist', 'label' => $this->headerLabel('AM', 'AM', $readableHeaders), 'width' => 6],
            ['key' => 'title', 'label' => $this->headerLabel('Titel', 'Titel', $readableHeaders), 'width' => 28],
            ['key' => 'description', 'label' => $this->headerLabel('AnmerkungenGD', 'Anmerkungen GD', $readableHeaders), 'width' => 28],
            ['key' => 'location', 'label' => $this->headerLabel('KircheOrt', 'Kirche/Ort', $readableHeaders), 'width' => 20],
            ['key' => 'city', 'label' => $this->headerLabel('Ort', 'Ort', $readableHeaders), 'width' => 18],
            ['key' => 'internal_remarks', 'label' => $this->headerLabel('AnmerkungenIntern', 'Anmerkungen intern', $readableHeaders), 'width' => 28],
            ['key' => 'announcements', 'label' => $this->headerLabel('ZusBekanntgaben', 'Zus. Bekanntgaben', $readableHeaders), 'width' => 28],
            [
                'key' => 'pastors',
                'label' => $readableHeaders ? $pastorLabel : $this->toPascalCaseHeading($pastorLabel),
                'width' => 24,
            ],
            [
                'key' => 'organists',
                'label' => $readableHeaders ? $organistLabel : $this->toPascalCaseHeading($organistLabel),
                'width' => 24,
            ],
            [
                'key' => 'sacristans',
                'label' => $readableHeaders ? $sacristanLabel : $this->toPascalCaseHeading($sacristanLabel),
                'width' => 24,
            ],
        ];

        if (! $servicesOnly) {
            array_splice(
                $columns,
                10,
                0,
                [['key' => 'event_class', 'label' => $this->headerLabel('VeranstaltungsTyp', 'Veranstaltungstyp', $readableHeaders), 'width' => 20]]
            );
        }

        foreach ($ministries as $ministry) {
            $title = MinistryService::title($ministry);
            $columns[] = [
                'key' => 'ministry:'.$ministry,
                'label' => $readableHeaders ? $title : $this->toPascalCaseHeading($title),
                'width' => 24,
            ];
        }

        return array_merge(
            $columns,
            [
                ['key' => 'offerings_counter1', 'label' => $this->headerLabel('Opferzaehler1', 'Opferzähler 1', $readableHeaders), 'width' => 14],
                ['key' => 'offerings_counter2', 'label' => $this->headerLabel('Opferzaehler2', 'Opferzähler 2', $readableHeaders), 'width' => 14],
                ['key' => 'offering_goal', 'label' => $this->headerLabel('OpferBestimmung', 'Opferbestimmung', $readableHeaders), 'width' => 28],
                ['key' => 'offering_description', 'label' => $this->headerLabel('OpferAnmerkungen', 'Opferanmerkungen', $readableHeaders), 'width' => 28],
                ['key' => 'offering_amount', 'label' => $this->headerLabel('OpferBetrag', 'Opferbetrag', $readableHeaders), 'width' => 14],
            ]
        );
    }

    /**
     * @param  string  $pascalCaseLabel  Column key in PascalCase.
     * @param  string  $readableLabel  Human readable label.
     * @param  bool  $readableHeaders  Whether to use readable headers.
     */
    protected function headerLabel(string $pascalCaseLabel, string $readableLabel, bool $readableHeaders): string
    {
        return $readableHeaders ? $readableLabel : $pascalCaseLabel;
    }

    /**
     * @param  string  $value  Heading text.
     */
    protected function toPascalCaseHeading(string $value): string
    {
        $words = preg_split('/[^[:alnum:]]+/u', $value) ?: [];
        $words = array_filter($words, fn (string $word) => $word !== '');

        return implode('', array_map(fn (string $word) => mb_convert_case($word, MB_CASE_TITLE, 'UTF-8'), $words));
    }

    /**
     * Resolve the value rendered in a single spreadsheet column.
     *
     * @param  Service  $service  Service whose data is rendered.
     * @param  string  $key  Column key identifying the requested value.
     * @param  array<int, string>  $ministries  Ministry identifiers selected for the report.
     * @param  Carbon  $localDate  Service date converted to the local timezone.
     * @return mixed Value for the requested column.
     */
    protected function resolveColumnValue(
        Service $service,
        string $key,
        array $ministries,
        Carbon $localDate
    ) {
        if (str_starts_with($key, 'ministry:')) {
            $category = substr($key, 9);
            if (! in_array($category, $ministries, true)) {
                return '';
            }

            return $this->peopleListFormatted($service->participantsByCategory($category));
        }

        return match ($key) {
            'liturgy' => $service->liturgicalInfo['Bezeichnung'] ?? '',
            'date' => ExcelDate::PHPToExcel($localDate->copy()->startOfDay()),
            'time' => ExcelDate::PHPToExcel($localDate),
            'hidden' => $service->hidden === true ? 'X' : '',
            'baptism' => $service->baptism === true ? 'X' : '',
            'eucharist' => $service->eucharist === true ? 'X' : '',
            'title' => $service->titleText(false, false),
            'description' => (string) $service->description,
            'location' => $service->locationText(),
            'city' => $service->city->name ?? '',
            'event_class' => $this->eventClassLabel($service->event_class),
            'internal_remarks' => (string) $service->internal_remarks,
            'announcements' => (string) $service->announcements,
            'pastors' => $this->peopleListFormatted($service->pastors),
            'organists' => $this->peopleListFormatted($service->organists),
            'sacristans' => $this->peopleListFormatted($service->sacristans),
            'offerings_counter1' => (string) $service->offerings_counter1,
            'offerings_counter2' => (string) $service->offerings_counter2,
            'offering_goal' => $service->offeringGoal(),
            'offering_description' => $service->offeringDescription(),
            'offering_amount' => is_numeric(str_replace(',', '.', (string) $service->offering_amount))
                ? (float) str_replace(',', '.', (string) $service->offering_amount)
                : (string) $service->offering_amount,
            default => '',
        };
    }

    /**
     * Resolve the fill color for the liturgical season of a service.
     *
     * @param  Service  $service  Service whose color is resolved.
     * @param  array<string, mixed>  $liturgy  Liturgical information for the service.
     * @return string ARGB color code used for the cell fill.
     */
    protected function resolveLiturgicalColor(Service $service, array $liturgy): string
    {
        $colors = [
            'white' => 'FFFFFFFF',
            'green' => 'FF00DA05',
            'purple' => 'FFDB05FF',
            'black' => 'FF808080',
            'red' => 'FFFF0000',
        ];

        if ($service->hasDescription('Konfirmation') || $service->hasDescription('Konfirmandenabendmahl')) {
            return $colors['red'];
        }

        $color = $liturgy['CSS-Farbe'] ?? 'white';

        return is_string($color) ? ($colors[$color] ?? $colors['white']) : $colors['white'];
    }

    /**
     * @param  string|null  $eventClass  Event class name.
     */
    protected function eventClassLabel(?string $eventClass): string
    {
        return match ($eventClass) {
            'service' => 'Gottesdienst',
            'event' => 'Andere Veranstaltung',
            default => (string) $eventClass,
        };
    }

    /**
     * @param  Collection<int, User>  $people  People to format.
     */
    protected function peopleListFormatted(Collection $people): string
    {
        $recs = [];
        foreach ($people as $person) {
            if ($person instanceof User) {
                $recs[] = $person->formattedName(User::NAME_FORMAT_FIRST_AND_LAST);
            }
        }

        return implode(', ', $recs);
    }

    /**
     * @param  int  $index  Zero-based column index.
     */
    protected function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $index--;
            $letter = chr(65 + ($index % 26)).$letter;
            $index = intdiv($index, 26);
        }

        return $letter;
    }

    /**
     * Find the one-based index of a column definition by its key.
     *
     * @param  array<int, array{key: string, label: string, width: int}>  $columns  Spreadsheet column definitions.
     * @param  string  $key  Key of the column to look up.
     * @return int One-based column index, falling back to the first column.
     */
    protected function findColumnIndex(array $columns, string $key): int
    {
        foreach ($columns as $index => $column) {
            if (($column['key'] ?? null) === $key) {
                return $index + 1;
            }
        }

        return 1;
    }
}
