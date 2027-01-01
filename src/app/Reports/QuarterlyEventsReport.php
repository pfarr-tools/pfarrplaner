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
use App\Models\Service;
use App\Services\FileNameService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Font;
use PhpOffice\PhpWord\Style\Section;

/**
 * Class QuarterlyEventsReport
 */
class QuarterlyEventsReport extends AbstractWordDocumentReport
{
    public const FILE_SIGNATURE = '35.2';

    public const FILE_TITLE = 'Quartalsprogramm';

    /**
     * @var string
     */
    public $title = 'Quartalsprogramm';

    /**
     * @var string
     */
    public $group = 'Listen';

    /**
     * @var string
     */
    public $description = 'Übersicht aller Termine für ein Quartal an einem bestimmten Veranstaltungsort';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $user = $this->authenticatedUser();
        $locations = Location::inCities($user->cities->pluck('id'))->get();

        return Inertia::render('Report/QuarterlyEvents/Setup', compact('locations'));
    }

    /**
     * @return string|void
     */
    public function render(Request $request)
    {
        $data = $request->validate(
            [
                'title' => 'required',
                'quarter' => 'required',
                'location' => 'required|int|exists:locations,id',
                'notes1' => 'nullable|string',
                'notes2' => 'nullable|string',
            ]
        );
        /** @var array{title: string, quarter: string, location: int|string, notes1?: string|null, notes2?: string|null} $data */
        $location = Location::findOrFail((int) $data['location']);
        $title = $data['title'] ?: 'Quartalsprogramm für '.$location->name;
        $quarter = Carbon::createFromFormat('Y-m-d', $data['quarter']);
        abort_unless($quarter instanceof Carbon, 400);
        $user = $this->authenticatedUser();

        $serviceList = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($quarter)->startOfDay()->utc(),
                end: CarbonImmutable::instance($quarter)->endOfQuarter()->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                locationIds: [$location->id],
                visibilities: [CalendarEntryVisibility::PUBLIC],
            ),
            CalendarAccessContext::guest(),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
            displayableAt: CarbonImmutable::instance($quarter),
        )->groupBy('key_date');

        $this->wordDocument->setDefaultFontName('Sarabun Light');
        $this->wordDocument->setDefaultFontSize(14);
        $section = $this->wordDocument->addSection(
            [
                'orientation' => Section::ORIENTATION_PORTRAIT,
                'marginTop' => Converter::cmToTwip(1.59),
                'marginBottom' => Converter::cmToTwip(2),
                'marginLeft' => Converter::cmToTwip(2),
                'marginRight' => Converter::cmToTwip(2.5),
            ]
        );

        $section->addText(
            $title,
            [
                'size' => 24,
                'bold' => true,
            ]
        );
        $sectionStyle = $section->getStyle();
        abort_unless($sectionStyle instanceof Section, 500);

        $section->addText('Für das '.$quarter->quarter.'. Quartal '.$quarter->year, ['size' => 18]);

        if (isset($data['notes1'])) {
            $section->addText(str_replace("\n", '<w:br />', $data['notes1']));
            $section->addText('');
        }

        // Fehlende Seitenmaße werden als 0 behandelt, damit die Tabellenbreite immer numerisch bleibt.
        $pageWidth = ($sectionStyle->getPageSizeW() ?? 0)
            - ($sectionStyle->getMarginLeft() ?? 0)
            - ($sectionStyle->getMarginRight() ?? 0);

        $this->wordDocument->addTableStyle(
            'table',
            [
                'unit' => 'dxa',
                'width' => $pageWidth,
                'borderSize' => 6,
                'borderColor' => '000000',
                'cellMargin' => Converter::cmToTwip(0.2),
            ],
            []
        );

        $table = $section->addTable('table');
        $table->addRow();
        $table->addCell()->addText('Datum', ['bold' => true]);
        $table->addCell()->addText('Uhrzeit', ['bold' => true]);
        /** @var string $pastorLabel */
        $pastorLabel = config('labels.pastor');
        /** @var string $organistLabel */
        $organistLabel = config('labels.organist');
        /** @var string $sacristanLabel */
        $sacristanLabel = config('labels.sacristan');
        if ((bool) $request->input('includePastor')) {
            $table->addCell()->addText($pastorLabel, ['bold' => true]);
        }
        if ((bool) $request->input('includeOrganist')) {
            $table->addCell()->addText($organistLabel, ['bold' => true]);
        }
        if ((bool) $request->input('includeSacristan')) {
            $table->addCell()->addText($sacristanLabel, ['bold' => true]);
        }
        if ((bool) $request->input('includeDescription')) {
            $table->addCell()->addText('Hinweise', ['bold' => true]);
        }

        foreach ($serviceList as $dayList) {
            foreach ($dayList as $service) {
                $table->addRow();
                $table->addCell()->addText($service->trueDate()?->isoFormat('dd, DD. MMMM') ?? '');
                $table->addCell()->addText($service->timeText());
                if ((bool) $request->input('includePastor')) {
                    $table->addCell()->addText($service->participantsText('P'));
                }
                if ((bool) $request->input('includeOrganist')) {
                    $table->addCell()->addText($service->participantsText('O'));
                }
                if ((bool) $request->input('includeSacristan')) {
                    $table->addCell()->addText($service->participantsText('M'));
                }
                if ((bool) $request->input('includeDescription')) {
                    $table->addCell()->addText(htmlspecialchars($service->descriptionText()));
                }
            }
        }

        if (isset($data['notes2'])) {
            $section->addText('');
            $section->addText(str_replace("\n", '<w:br />', $data['notes2']));
        }

        if ((bool) $request->input('includeContact')) {
            if (($x = $user->office) !== null && $x !== '') {
                $data[] = $x;
            }
            $data[] = $user->fullName();
            if (($x = $user->phone) !== null && $x !== '') {
                $data[] = 'Tel. '.$x;
            }
            $data[] = $user->email;

            $section->addText('');
            $run = $section->addTextRun();
            $run->addText('Weitere Informationen:', ['underline' => Font::UNDERLINE_SINGLE]);
            $run->addText('<w:br />');
            $run->addText(implode(', ', $data));
        }

        $section->addText(
            'Stand: '.Carbon::now()->setTimezone(new DateTimeZone('Europe/Berlin'))->format('d.m.Y, H:i').' Uhr',
            ['size' => 7]
        );

        $user->setSetting('quarterly_events_report_title', $request->input('title', ''));
        $user->setSetting('quarterly_events_report_notes1', $request->input('notes1', ''));
        $user->setSetting('quarterly_events_report_notes2', $request->input('notes2', ''));

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE,
                'docx',
                static::FILE_SIGNATURE,
                $quarter,
                false,
                null,
                'Y-Q'.$quarter->quarter,
            )
        );
    }
}
