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
use App\Models\Places\City;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\LiturgyService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Tab;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Class BulletinReport
 */
class BulletinReport extends AbstractWordDocumentReport
{
    public const FILE_SIGNATURE = '91.8';

    public const string FILE_TITLE = 'Gottesdienstliste Gemeindebrief';

    /**
     * @var string
     */
    public $title = 'Gemeindebrief';

    /**
     * @var string
     */
    public $group = 'Listen';

    /**
     * @var string
     */
    public $description = 'Gottesdienstliste für den Gemeindebrief';

    /**
     * @var string[]
     */
    public $formats = ['Tailfingen', 'Truchtelfingen', 'Gäufelden'];

    /** @var array<int, mixed> */
    public $cities = [];

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $cities = $this->authenticatedUser()->cities;
        $formats = $this->formats;

        return Inertia::render('Report/Bulletin/Setup', compact('cities', 'formats'));
    }

    /**
     * @return RedirectResponse|string
     */
    public function render(Request $request)
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(
            [
                'includeCities' => 'required',
                'includeCities.*' => 'int|exists:cities,id',
                'start' => 'required|date',
                'end' => 'required|date',
                'format' => 'nullable',
            ]
        );

        /** @var array<int, int> $includeCities */
        $includeCities = $data['includeCities'];
        $cities = City::whereIn('id', $includeCities)->get();

        /** @var string $startDate */
        $startDate = $data['start'];
        /** @var string $endDate */
        $endDate = $data['end'];
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);
        $serviceList = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($start)->startOfDay()->utc(),
                end: CarbonImmutable::instance($end)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                cityIds: array_values(array_map('intval', $includeCities)),
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            displayableAt: CarbonImmutable::instance($start),
        )->groupBy('key_date');

        $this->cities = $includeCities;

        /** @var string $formatInput */
        $formatInput = $data['format'] ?? $this->formats[0];
        $format = ucfirst(Str::slug($formatInput));

        $renderMethod = "render{$format}Format";
        if (method_exists($this, $renderMethod)) {
            /** @var RedirectResponse|string $result */
            $result = $this->$renderMethod($serviceList);

            return $result;
        } else {
            return redirect()->route('reports.setup', $this->getKey());
        }
    }

    /**
     * @param  $days
     */
    /**
     * @param  array<int|string, array<int, Service>>  $serviceList  Services grouped by day.
     * @return BinaryFileResponse
     */
    public function renderTailfingenFormat($serviceList)
    {
        $section = $this->commonDocumentSetup();
        $table = $section->addTable('table');

        /** @var Service|null $lastService */
        $lastService = null;
        foreach ($serviceList as $dayList) {
            $ctr = 0;
            foreach ($dayList as $service) {
                $lastService = $service;
                $ctr++;
                $textRun = $section->addTextRun('list');
                if ($ctr == 1) {
                    $textRun->addText($service->trueDate()->format('d.m.Y'));
                }
                if ($ctr == 2) {
                    /** @var array{Bezeichnung?: string, 0?: array{Bezeichnung?: string, Predigt?: array{Bibelstelle?: string}}} $liturgy */
                    $liturgy = LiturgyService::getLiturgyInfoByDate($service->trueDate());
                    $textRun->addText(htmlspecialchars($liturgy['Bezeichnung'] ?? ''));
                }
                $textRun->addText("\t");
                $textRun->addText($service->timeText()."\t");
                if (! $service->location instanceof Location) {
                    $textRun->addText(htmlspecialchars($service->special_location ?? '')."\t");
                } else {
                    $textRun->addText(htmlspecialchars($service->location->name)."\t");
                }
                $textRun->addText(htmlspecialchars($service->participantsText('P', false, false)));
                if (($x = $service->titleAndDescriptionCombinedText()) !== '') {
                    $textRun->addText(' - '.htmlspecialchars($x));
                }
            }
            $textRun = $section->addTextRun('list');
        }

        return $this->sendToBrowser(
            FileNameService::make(
                static::FILE_TITLE,
                '.docx',
                static::FILE_SIGNATURE,
                $lastService !== null ? $lastService->date : Carbon::now())
        );
    }

    /**
     * @return Section
     */
    public function commonDocumentSetup()
    {
        $this->wordDocument->addParagraphStyle(
            'list',
            [
                'tabs' => [
                    new Tab('left', (int) Converter::cmToTwip(4.5)),
                    new Tab('left', (int) Converter::cmToTwip(6.7)),
                    new Tab('left', (int) Converter::cmToTwip(9)),
                ],
                'spaceAfter' => 0,
            ]
        );
        $this->wordDocument->setDefaultFontName('Sarabun Light');
        $this->wordDocument->setDefaultFontSize(10);
        $section = $this->wordDocument->addSection(
            [
                'marginTop' => (int) Converter::cmToTwip(1.9),
                'marginBottom' => (int) Converter::cmToTwip(0.25),
                'marginLeft' => (int) Converter::cmToTwip(1.59),
                'marginRight' => (int) Converter::cmToTwip(0.25),
            ]
        );

        return $section;
    }

    /**
     * @param  $days
     */
    /**
     * @param  array<int|string, array<int, Service>>  $serviceList  Services grouped by day.
     * @return BinaryFileResponse
     */
    public function renderTruchtelfingenFormat($serviceList)
    {
        $section = $this->commonDocumentSetup();
        $table = $section->addTable('table');

        foreach ($serviceList as $day => $dayList) {
            /** @var array{Bezeichnung?: string, 0?: array{Bezeichnung?: string, Predigt?: array{Bibelstelle?: string}}} $liturgy */
            $liturgy = LiturgyService::getLiturgyInfoByDate(Carbon::parse((string) $day));
            /** @var Service $service */
            $first = true;
            foreach ($dayList as $service) {
                $table->addRow();
                $table->addCell((int) Converter::cmToTwip(2.5))->addText($first ? ($liturgy['Bezeichnung'] ?? '') : '');
                $table->addCell((int) Converter::cmToTwip(1.73))->addText($first ? $service->trueDate()->format('d.m.Y') : '');
                $table->addCell((int) Converter::cmToTwip(1.58))->addText($service->timeText());
                $table->addCell((int) Converter::cmToTwip(2.11))->addText($service->locationText());
                $table->addCell((int) Converter::cmToTwip(2.32))->addText($service->descriptionText());
                $table->addCell((int) Converter::cmToTwip(3.52))->addText($service->participantsText('P', false, false));
                $table->addCell((int) Converter::cmToTwip(2.25))->addText(
                    isset($liturgy[0]['Predigt']) ? ($liturgy[0]['Predigt']['Bibelstelle'] ?? '') : ''
                );
                $table->addCell((int) Converter::cmToTwip(2.5))->addText(
                    $service->offeringGoal() !== '' ? 'Opfer für '.$service->offeringGoal() : ''
                );
                $first = false;
            }
        }

        return $this->sendToBrowser(
            FileNameService::make(
                static::FILE_TITLE,
                '.docx',
                static::FILE_SIGNATURE,
                Carbon::now())
        );

    }

    /**
     * @param  array<int|string, array<int, Service>>  $serviceList  Services grouped by day.
     * @return BinaryFileResponse
     */
    public function renderGaufeldenFormat($serviceList)
    {
        $this->wordDocument->setDefaultFontSize(10);
        $this->wordDocument->setDefaultFontName('Lora');
        $section = $this->commonDocumentSetup();
        /** @var string $locale */
        $locale = config('app.locale');
        Carbon::setLocale($locale);

        /** @var Service|null $lastService */
        $lastService = null;
        foreach ($serviceList as $date => $services) {
            $run = $section->addTextRun(['spaceAfter' => 0]);
            $dayDate = Carbon::parse($date)->startOfDay();

            /** @var array{Bezeichnung?: string, 0?: array{Bezeichnung?: string, Predigt?: array{Bibelstelle?: string}}} $liturgy */
            $liturgy = LiturgyService::getLiturgyInfoByDate($dayDate);

            $run->addText(
                substr($dayDate->getTranslatedDayName(), 0, 2)
                .'., '
                .$dayDate->format('d. ')
                .$dayDate->getTranslatedMonthName(),
                ['name' => 'Lora', 'bold' => true, 'size' => 10]
            );
            if (count($liturgy) > 0) {
                $run->addText(' | '.($liturgy[0]['Bezeichnung'] ?? ''), ['name' => 'Lora', 'bold' => true, 'size' => 8]);
            }

            $index = 0;
            foreach ($services as $service) {
                $lastService = $service;
                $run = $section->addTextRun([
                    'tabs' => [
                        new Tab('left', (int) Converter::cmToTwip(2)),
                        new Tab('left', (int) Converter::cmToTwip(4.5)),
                        new Tab('left', (int) Converter::cmToTwip(8.5)),
                    ],
                    'indentation' => [
                        'left' => (int) Converter::cmToTwip(8.5),
                        'hanging' => (int) Converter::cmToTwip(8.5),
                    ],
                    'spaceAfter' => 0,
                ]
                );
                $run->addText($service->timeText()."\t", ['name' => 'Lora']);

                $location = $service->locationText();
                // if (!Str::contains($location, $service->city->name)) $location .= ' '.$service->city->name;
                $run->addText(($service->city->name ?? '')."\t", ['name' => 'Lora', 'bold' => true, 'size' => 10, 'color' => 'a1a1a1']);
                $run->addText($location."\t", ['name' => 'Lora', 'bold' => false, 'size' => 10]);

                $description = $service->description;
                if ($description !== null && $description !== '' && substr($description, 0, 1) == '"') {
                    $run->addText($description."\t", ['name' => 'Lora']);
                }

                $run->addText(
                    $service->titleText(false).' mit '
                    .$service->participantsText('P', true),
                    ['name' => 'Lora']
                );

            }

            $run->addTextBreak();

        }

        return $this->sendToBrowser(
            FileNameService::make(
                static::FILE_TITLE,
                '.docx',
                static::FILE_SIGNATURE,
                $lastService !== null ? $lastService->date : Carbon::now())
        );
    }
}
