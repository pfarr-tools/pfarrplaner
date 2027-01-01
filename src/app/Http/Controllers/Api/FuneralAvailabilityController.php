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

namespace App\Http\Controllers\Api;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Funeral;
use App\Models\Service;
use App\Services\FuneralAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

/**
 * Liefert Pool- und Verfügbarkeitsdaten für berechtigte aktive Poolmaster:innen.
 */
class FuneralAvailabilityController
{
    /**
     * Liefert die aktiven Poolmaster-Dienste des angemeldeten Benutzers für eine Gemeinde.
     *
     * @param  Request  $request  Authentifizierte Anfrage.
     * @param  City  $city  Ausgewählte Kirchengemeinde.
     * @return JsonResponse Aktive, gemeinderelevante Poolmaster-Dienste.
     */
    #[OA\Get(
        path: '/funeral-availability/cities/{city}/pools',
        operationId: 'funeralAvailabilityPools',
        summary: 'Active poolmaster duties for a city',
        tags: ['Pool'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [new OA\Parameter(name: 'city', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Active poolmaster duties', content: new OA\JsonContent(ref: '#/components/schemas/FuneralAvailabilityPoolsResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function pools(Request $request, City $city): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('create', Funeral::class);

        $today = now('Europe/Berlin')->toDateString();
        $masters = Poolmaster::query()
            ->with(['pool.users', 'pool.cities'])
            ->where('user_id', $user->id)
            ->whereDate('start', '<=', $today)
            ->whereDate('end', '>=', $today)
            ->whereHas('pool.cities', static fn (Builder $query) => $query->whereKey($city->id))
            ->get();

        return response()->json([
            'pools' => $masters->map(static fn (Poolmaster $master): array => [
                'id' => $master->id,
                'start' => $master->start?->toDateString(),
                'end' => $master->end?->toDateString(),
                'pool' => [
                    'id' => $master->pool?->id,
                    'name' => $master->pool?->name,
                    'users' => $master->pool?->users->map(static fn (User $member): array => [
                        'id' => $member->id,
                        'name' => $member->name,
                        'phone' => $member->phone,
                        'email' => $member->email,
                    ])->values(),
                ],
            ])->values(),
        ]);
    }

    /**
     * Ermittelt Poolmitglieder und deren Verfügbarkeit an einem gewählten Tag.
     *
     * Der aktive Dienst und die Gemeindezugehörigkeit werden bei jedem Abruf
     * erneut serverseitig geprüft.
     *
     * @param  Request  $request  Authentifizierte Anfrage.
     * @param  Poolmaster  $poolmaster  Ausgewählter Poolmaster-Dienst.
     * @param  City  $city  Ausgewählte Gemeinde.
     * @param  string  $date  ISO-Kalendertag in Europe/Berlin.
     * @param  FuneralAvailabilityService  $availability  Verfügbarkeitsservice.
     * @return JsonResponse Verfügbarkeitsübersicht.
     */
    #[OA\Get(
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/{date}',
        operationId: 'funeralAvailabilityMembers',
        summary: 'Pool member availability for a date',
        tags: ['Pool'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'poolmaster', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'date', in: 'path', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'exclude_service_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pool member availability', content: new OA\JsonContent(ref: '#/components/schemas/FuneralAvailabilityMembersResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function members(
        Request $request,
        Poolmaster $poolmaster,
        City $city,
        string $date,
        FuneralAvailabilityService $availability
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::authorize('create', Funeral::class);
        $poolmaster->loadMissing(['pool.users', 'pool.cities']);
        $this->authorizeActivePoolmaster($user, $poolmaster, $city);
        $pool = $poolmaster->pool;
        abort_unless($pool instanceof Pool, 403);
        /** @var Collection<int, User> $poolUsers */
        $poolUsers = $pool->users;

        try {
            $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Berlin');
        } catch (\Throwable) {
            abort(422, 'Ungültiges Beerdigungsdatum.');
        }
        abort_unless($day instanceof CarbonImmutable && $day->format('Y-m-d') === $date, 422);

        $excludedServiceId = $request->integer('exclude_service_id') ?: null;
        if ($excludedServiceId !== null) {
            $service = Service::query()->findOrFail($excludedServiceId);
            Gate::authorize('update', $service);
            abort_unless($service->funerals()->exists(), 403);
        }

        return response()->json([
            'date' => $date,
            'users' => $availability->availabilityForUsers(
                $poolUsers,
                $date,
                $excludedServiceId
            ),
        ]);
    }

    /**
     * Liefert Anwesenheitsstatus und freigegebene Kontaktdaten der zuständigen Person.
     *
     * Vertrauliche Abwesenheitsgründe werden nicht übertragen.
     *
     * @param  Request  $request  Authentifizierte Anfrage.
     * @param  Poolmaster  $poolmaster  Aktiver Poolmaster-Dienst.
     * @param  City  $city  Ausgewählte Gemeinde.
     * @param  User  $pastor  Regulär zuständige Pfarrer:in.
     * @return JsonResponse Status und Kontaktdaten.
     */
    #[OA\Get(
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/context',
        operationId: 'funeralAvailabilityPastorContext',
        summary: 'Availability context of the responsible pastor',
        tags: ['Pool'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'poolmaster', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'pastor', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Pastor context', content: new OA\JsonContent(ref: '#/components/schemas/FuneralPastorContextResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function pastorContext(Request $request, Poolmaster $poolmaster, City $city, User $pastor): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('create', Funeral::class);
        $poolmaster->loadMissing(['pool.users', 'pool.cities']);
        $this->authorizeActivePoolmaster($actor, $poolmaster, $city);
        $this->authorizePastorAccess($actor, $poolmaster, $pastor);

        $nowUtc = now('Europe/Berlin')->setTimezone('UTC');
        $absence = Absence::query()
            ->without(['user', 'replacements', 'attachments'])
            ->where('user_id', $pastor->id)
            ->where('from', '<=', $nowUtc)
            ->where('to', '>=', $nowUtc)
            ->orderByDesc('to')
            ->first(['id', 'to']);

        return response()->json([
            'absent' => $absence !== null,
            'absence_end' => $absence?->to?->setTimezone('Europe/Berlin')->toDateString(),
            'pastor' => [
                'id' => $pastor->id,
                'name' => $pastor->name,
                'phone' => $pastor->phone,
                'email' => $pastor->email,
            ],
        ]);
    }

    /**
     * Liefert die Kalenderkonfiguration der zuständigen Person nach Dienstende.
     *
     * @param  Request  $request  Authentifizierte Anfrage.
     * @param  Poolmaster  $poolmaster  Aktiver Poolmaster-Dienst.
     * @param  City  $city  Ausgewählte Gemeinde.
     * @param  User  $pastor  Regulär zuständige Pfarrer:in.
     * @param  FuneralAvailabilityService  $availability  Verfügbarkeitsservice.
     * @return JsonResponse Kalenderdaten und Hinweis auf direkten Kontakt.
     */
    #[OA\Get(
        path: '/funeral-availability/pools/{poolmaster}/cities/{city}/pastors/{pastor}/after-duty',
        operationId: 'funeralAvailabilityAfterDuty',
        summary: 'Availability calendar after a poolmaster duty',
        tags: ['Pool'],
        security: [['sanctumBearer' => []], ['legacyApiToken' => []]],
        parameters: [
            new OA\Parameter(name: 'poolmaster', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'city', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'pastor', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Availability after duty', content: new OA\JsonContent(ref: '#/components/schemas/FuneralAfterDutyResponse')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Forbidden'),
        ]
    )]
    public function afterDuty(
        Request $request,
        Poolmaster $poolmaster,
        City $city,
        User $pastor,
        FuneralAvailabilityService $availability
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);
        Gate::authorize('create', Funeral::class);
        $poolmaster->loadMissing(['pool.users', 'pool.cities']);
        $this->authorizeActivePoolmaster($actor, $poolmaster, $city);
        $this->authorizePastorAccess($actor, $poolmaster, $pastor);

        return response()->json($availability->afterPoolmasterAvailability($poolmaster, $pastor));
    }

    /**
     * Prüft, dass der Dienst aktuell dem Benutzer gehört und die Gemeinde abdeckt.
     *
     * @param  User  $actor  Angemeldete Person.
     * @param  Poolmaster  $poolmaster  Zu prüfender Poolmaster-Dienst.
     * @param  City  $city  Zu prüfende Gemeinde.
     */
    private function authorizeActivePoolmaster(User $actor, Poolmaster $poolmaster, City $city): void
    {
        $today = now('Europe/Berlin')->toDateString();
        $pool = $poolmaster->pool;
        abort_unless(
            $poolmaster->user_id === $actor->id
                && $poolmaster->start->toDateString() <= $today
                && $poolmaster->end->toDateString() >= $today
                && $pool !== null
                && $pool->cities->contains('id', $city->id),
            403
        );
    }

    /**
     * Prüft den Zugriff auf Kontaktdaten einer Person aus dem Pool oder Sichtbereich.
     *
     * @param  User  $actor  Angemeldete Person.
     * @param  Poolmaster  $poolmaster  Geprüfter Poolmaster-Dienst.
     * @param  User  $pastor  Ausgewählte Person.
     */
    private function authorizePastorAccess(User $actor, Poolmaster $poolmaster, User $pastor): void
    {
        $pool = $poolmaster->pool;
        abort_unless($pool !== null && (
            $pool->users->contains('id', $pastor->id)
            || User::visibleFor($actor)->whereKey($pastor->id)->exists()
        ), 403);
    }
}
