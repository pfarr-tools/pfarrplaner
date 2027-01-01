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
use App\Documents\PDF;
use App\Models\Leave\Absence;
use App\Services\FileNameService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** PDF report for leave request forms. */
class LeaveRequestFormReport extends AbstractPDFDocumentReport
{
    public const FILE_SIGNATURE = '21.1';

    public const FILE_TITLE = 'Urlaubsantrag';

    /**
     * @var string
     */
    public $title = 'Urlaubsantrag';

    /**
     * @var string
     */
    public $group = 'Formulare';

    /**
     * @var string
     */
    public $description = 'Urlaubsantrag für das Dekanatamt';

    protected $inertia = true;

    /**
     * Returns true if the report is active for the current user
     */
    public function isActive(): bool
    {
        return $this->authenticatedUser()->isPastor;
    }

    /**
     * Show upcoming absences of the authenticated user for report setup.
     *
     * @return Response Inertia response with the report setup page.
     */
    public function setup(): Response
    {
        $user = $this->authenticatedUser();
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $now = CarbonImmutable::now();
        $absences = app(CalendarEventQueryService::class)->absences(
            new CalendarQuery(
                start: $now->utc(),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['absence'],
                userIds: [$userId],
            ),
            app(CalendarAccessService::class)->forUser($user, [$userId]),
        )->filter(
            static fn (Absence $absence): bool => $absence->from !== null
                && $absence->from->greaterThan($now),
        )->values();

        return Inertia::render('Report/LeaveRequestForm/Setup', compact('absences'));
    }

    /**
     * Render the absence confirmation as a downloadable PDF document.
     *
     * @param  Request  $request  Report request containing the absence id.
     * @return mixed PDF download response.
     */
    public function render(Request $request)
    {
        /** @var array<string, mixed> $data */
        $data = $request->validate(['absence' => 'required|int|exists:absences,id']);
        /** @var int|string $absenceId */
        $absenceId = $data['absence'];
        $user = $this->authenticatedUser();
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 401);
        $absence = app(CalendarEventQueryService::class)->absences(
            new CalendarQuery(
                start: CarbonImmutable::parse('1900-01-01 00:00:00', 'UTC'),
                end: CarbonImmutable::parse('2999-12-31 23:59:59', 'UTC'),
                sourceTypes: ['absence'],
                sourceIds: [(string) $absenceId],
                userIds: [$userId],
            ),
            app(CalendarAccessService::class)->forUser($user, [$userId]),
        )->first();
        abort_unless($absence instanceof Absence, 404);
        $data['absence'] = $absence;

        $days = $absence->to->diff($absence->from)->days;
        // Bei einem unvollständigen Zeitraum zählt die Abwesenheit als ein Tag.
        $data['duration'] = ($days === false ? 0 : $days) + 1;

        $packageContents = file_get_contents(base_path('package.json'));
        if ($packageContents === false) {
            throw new \RuntimeException('Die Anwendungsmetadaten konnten nicht gelesen werden.');
        }
        /** @var array<string, mixed> $packageConfig */
        $packageConfig = json_decode($packageContents, true);
        $data['version'] = $packageConfig['version'];

        $pdf = PDF::fromView($this->getRenderViewName(), $data, $this->header, $this->footer);

        $filename = FileNameService::make(
            self::FILE_TITLE,
            'pdf',
            self::FILE_SIGNATURE,
            [$absence->from, $absence->to],
            false,
            $this->authenticatedUser(),
        );

        $tempFile = tempnam(sys_get_temp_dir(), $filename);
        $pdf->save($tempFile);

        return response()->download($tempFile, $filename, ['Content-Type', 'application/pdf']);

    }
}
