<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Http\Controllers;

use App\Http\Requests\CalendarConnectionRequest;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** Manages the authenticated user's external calendar connections. */
class CalendarConnectionController extends Controller
{
    /** Require an authenticated user for every calendar connection action. */
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Show the form for creating a calendar connection.
     *
     * @param  Request  $request  Authenticated request.
     * @return Response Setup form with the user's cities.
     */
    public function create(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        Gate::authorize('create', CalendarConnection::class);

        return Inertia::render('CalendarConnections/Setup', [
            'calendarConnection' => [
                'title' => '',
                'include_vacations' => 0,
                'include_hidden' => false,
                'include_alternate' => false,
                'include_rite_anniversaries' => false,
                'cities' => [],
            ],
            'cities' => $this->citiesFor($user),
        ]);
    }

    /**
     * Show the form for editing an owned calendar connection.
     *
     * @param  Request  $request  Authenticated request.
     * @param  CalendarConnection  $calendarConnection  Connection being edited.
     * @return Response Setup form with the selected connection and available cities.
     */
    public function edit(Request $request, CalendarConnection $calendarConnection): Response
    {
        Gate::authorize('update', $calendarConnection);
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $calendarConnection->loadMissing('cities');

        return Inertia::render('CalendarConnections/Setup', [
            'calendarConnection' => $this->connectionData($calendarConnection),
            'cities' => $this->citiesFor($user),
        ]);
    }

    /**
     * Create a connection for the authenticated user.
     *
     * @param  CalendarConnectionRequest  $request  Validated connection form.
     * @return RedirectResponse Redirect back to the profile's calendar tab.
     */
    public function store(CalendarConnectionRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $data = $request->validated();
        /** @var array<string, array{connection_type: int|string}> $citySettings */
        $citySettings = $data['cities'] ?? [];

        DB::transaction(function () use ($user, $data, $citySettings): void {
            $connection = $user->calendarConnections()->create($this->connectionAttributes($data));
            $this->syncCities($connection, $citySettings);
        });

        return $this->profileRedirect();
    }

    /**
     * Update an owned connection and its selected cities.
     *
     * @param  CalendarConnectionRequest  $request  Validated connection form.
     * @param  CalendarConnection  $calendarConnection  Connection being updated.
     * @return RedirectResponse Redirect back to the profile's calendar tab.
     */
    public function update(
        CalendarConnectionRequest $request,
        CalendarConnection $calendarConnection
    ): RedirectResponse {
        Gate::authorize('update', $calendarConnection);
        $data = $request->validated();
        /** @var array<string, array{connection_type: int|string}> $citySettings */
        $citySettings = $data['cities'] ?? [];

        DB::transaction(function () use ($calendarConnection, $data, $citySettings): void {
            $calendarConnection->update($this->connectionAttributes($data));
            $this->syncCities($calendarConnection, $citySettings);
        });

        return $this->profileRedirect();
    }

    /**
     * Delete an owned connection.
     *
     * @param  CalendarConnection  $calendarConnection  Connection being deleted.
     * @return RedirectResponse Redirect back to the profile's calendar tab.
     */
    public function destroy(CalendarConnection $calendarConnection): RedirectResponse
    {
        Gate::authorize('delete', $calendarConnection);
        $calendarConnection->delete();

        return $this->profileRedirect();
    }

    /**
     * Get the cities assigned directly to a user for the setup form.
     *
     * @param  User  $user  User whose cities are available for syncing.
     * @return array<int, array{id: int|string, name: string}> Sorted city choices.
     */
    private function citiesFor(User $user): array
    {
        return $user->cities()
            ->orderBy('cities.name')
            ->get(['cities.id', 'cities.name'])
            ->map(static function (City $city): array {
                $cityId = $city->getKey();
                assert(is_int($cityId) || is_string($cityId));

                return [
                    'id' => $cityId,
                    'name' => (string) $city->name,
                ];
            })
            ->all();
    }

    /**
     * Restrict persisted attributes to the fields supported by the form.
     *
     * @param  array<string, mixed>  $data  Validated form data.
     * @return array<string, mixed> Connection attributes.
     */
    private function connectionAttributes(array $data): array
    {
        return [
            'title' => $data['title'],
            'include_vacations' => $data['include_vacations'] ?? 0,
            'include_hidden' => (bool) ($data['include_hidden'] ?? false),
            'include_alternate' => (bool) ($data['include_alternate'] ?? false),
            'include_rite_anniversaries' => (bool) ($data['include_rite_anniversaries'] ?? false),
        ];
    }

    /**
     * Replace the cities included in a calendar connection.
     *
     * @param  CalendarConnection  $calendarConnection  Connection receiving the city set.
     * @param  array<string, array{connection_type: int|string}>  $cities  Validated city settings.
     */
    private function syncCities(CalendarConnection $calendarConnection, array $cities): void
    {
        $cityMappings = [];
        foreach ($cities as $cityId => $settings) {
            $connectionType = (int) $settings['connection_type'];
            if ($connectionType > 0) {
                $cityMappings[(int) $cityId] = ['connection_type' => $connectionType];
            }
        }

        $calendarConnection->cities()->sync($cityMappings);
    }

    /**
     * Return to the profile's calendar connection tab after a mutation.
     *
     * @return RedirectResponse Profile redirect.
     */
    private function profileRedirect(): RedirectResponse
    {
        return redirect()->route('user.profile', ['tab' => 'calendarConnections']);
    }

    /**
     * Build the safe form payload for a connection without exposing its owner model.
     *
     * @param  CalendarConnection  $calendarConnection  Connection displayed in the form.
     * @return array<string, mixed> Form data.
     */
    private function connectionData(CalendarConnection $calendarConnection): array
    {
        return [
            'id' => $calendarConnection->getKey(),
            'title' => (string) $calendarConnection->title,
            'include_vacations' => $calendarConnection->include_vacations,
            'include_hidden' => (bool) $calendarConnection->include_hidden,
            'include_alternate' => (bool) $calendarConnection->include_alternate,
            'include_rite_anniversaries' => (bool) $calendarConnection->include_rite_anniversaries,
            'cities' => $calendarConnection->cities
                ->map(static fn (City $city): array => [
                    'id' => $city->getKey(),
                    'name' => (string) $city->name,
                    'pivot' => ['connection_type' => $city->pivot->connection_type],
                ])
                ->all(),
        ];
    }
}
