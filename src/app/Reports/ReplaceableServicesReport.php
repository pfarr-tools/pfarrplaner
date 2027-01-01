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
use App\Models\People\ListedPerson;
use App\Models\People\Team;
use App\Models\People\User;
use App\Models\Service;
use App\Services\FileNameService;
use App\Services\MinistryService;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Class PersonReport
 */
class ReplaceableServicesReport extends AbstractPDFDocumentReport
{
    public const FILE_TITLE = 'Gottesdienstvertretung';

    public const FILE_SIGNATURE = '50.0';

    /**
     * @var string
     */
    public $title = 'Zu vertretende Dienste';

    /**
     * @var string
     */
    public $group = 'Listen';

    /**
     * @var string
     */
    public $description = 'Liste mit allen Gottesdiensten und Kasualien einer Person innerhalb eines bestimmten Zeitraums';

    protected $inertia = true;

    /**
     * @return Response
     */
    public function setup()
    {
        $users = User::visibleFor($this->authenticatedUser())->get();

        return Inertia::render('Report/ReplaceableServices/Setup', compact('users'));
    }

    /**
     * @return mixed The generated PDF response.
     */
    public function render(Request $request)
    {
        $data = $request->validate(
            [
                'person' => 'required|int|exists:users,id',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );
        /** @var array{person: int|string, start: string, end: string} $data */
        $user = User::findOrFail((int) $data['person']);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 404);
        $startDate = Carbon::parse($data['start']);
        $endDate = Carbon::parse($data['end']);
        $context = app(CalendarAccessService::class)->forUser($this->authenticatedUser());
        $allUserServices = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($startDate)->startOfDay()->utc(),
                end: CarbonImmutable::instance($endDate)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                userIds: [$userId],
            ),
            $context,
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );
        $services = $allUserServices->filter(
            static fn (Service $service): bool => $service->funerals->isEmpty()
                && $service->weddings->isEmpty(),
        )->values();

        $weddings = new EloquentCollection;
        $funerals = new EloquentCollection;
        $baptisms = new EloquentCollection;
        foreach ($allUserServices as $service) {
            foreach ($service->weddings as $wedding) {
                if (is_object($wedding)) {
                    $wedding->setRelation('service', $service);
                    $weddings->push($wedding);
                }
            }
            foreach ($service->funerals as $funeral) {
                if (is_object($funeral)) {
                    $funeral->setRelation('service', $service);
                    $funerals->push($funeral);
                }
            }
            foreach ($service->baptisms as $baptism) {
                if (is_object($baptism)) {
                    $baptism->setRelation('service', $service);
                    $baptisms->push($baptism);
                }
            }
        }

        return $this->sendToBrowser(
            FileNameService::make(
                self::FILE_TITLE,
                'pdf',
                static::FILE_SIGNATURE,
                [$data['start'], $data['end']],
                false,
                $user
            ),
            [
                'start' => $request->input('start'),
                'end' => $request->input('end'),
                'user' => $user,
                'services' => $services,
                'baptisms' => $baptisms,
                'funerals' => $funerals,
                'weddings' => $weddings,
            ],
            ['format' => 'A4']
        );
    }

    /**
     * Show the wizard for replacing services of a selected person.
     *
     * @return Response The Inertia response containing the wizard data.
     */
    public function wizard(Request $request): Response
    {
        $data = $request->validate(
            [
                'person' => 'required|int|exists:users,id',
                'start' => 'required|date',
                'end' => 'required|date',
            ]
        );
        /** @var array{person: int|string, start: string, end: string} $data */
        $user = User::findOrFail((int) $data['person']);
        $people = ListedPerson::select(['id', 'name'])
            ->visibleFor($this->authenticatedUser())
            ->get();
        $teams = Team::with('users')->get();
        $startDate = Carbon::parse($data['start']);
        $endDate = Carbon::parse($data['end']);
        $userId = $user->getKey();
        abort_unless(is_int($userId) || is_string($userId), 404);
        $authorizedServices = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: CarbonImmutable::instance($startDate)->startOfDay()->utc(),
                end: CarbonImmutable::instance($endDate)->endOfDay()->addSecond()->utc(),
                sourceTypes: ['service'],
                userIds: [$userId],
            ),
            app(CalendarAccessService::class)->forUser($this->authenticatedUser()),
            filter: static fn (Service $service): bool => $service->event_class === 'service',
        );
        $services = [];
        foreach ($authorizedServices as $service) {
            foreach ($service->participants as $participant) {
                if (! $participant instanceof User) {
                    continue;
                }
                $participantId = $participant->getKey();
                if ((! is_int($participantId) && ! is_string($participantId))
                    || (string) $participantId !== (string) $userId) {
                    continue;
                }
                $pivot = $participant->getRelation('pivot');
                $category = $pivot instanceof Pivot ? $pivot->getAttribute('category') : null;
                if (! is_scalar($category)) {
                    continue;
                }
                $services[] = [
                    'category' => (string) $category,
                    'service' => $service,
                ];
            }
        }
        usort(
            $services,
            static function (array $left, array $right): int {
                $leftService = $left['service'] ?? null;
                $rightService = $right['service'] ?? null;
                $leftTimestamp = $leftService instanceof Service && $leftService->date instanceof Carbon
                    ? $leftService->date->getTimestamp()
                    : 0;
                $rightTimestamp = $rightService instanceof Service && $rightService->date instanceof Carbon
                    ? $rightService->date->getTimestamp()
                    : 0;

                return $leftTimestamp <=> $rightTimestamp;
            },
        );

        $ministries = MinistryService::POMA();

        return Inertia::render('Report/ReplaceableServices/Wizard', compact('user', 'people', 'services', 'ministries', 'teams'));
    }
}
