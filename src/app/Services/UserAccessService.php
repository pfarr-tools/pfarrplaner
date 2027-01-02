<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace App\Services;

use App\Models\People\User;
use App\Models\Places\City;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Verwaltet Gemeindeberechtigungen und daraus abgeleitete Schreibrechte eines
 * Benutzers.
 */
class UserAccessService
{
    /**
     * Erzeugt den Dienst mit den benötigten Fach- und Einstellungsdiensten.
     */
    public function __construct(
        private readonly UserLeaveService $leave,
        private readonly SettingsService $settings,
        private readonly UserSubscriptionService $subscriptions,
    ) {}

    /**
     * Liefert alle Gemeinden, auf die der Benutzer schreibend zugreifen darf.
     *
     * @return Collection<int, City>
     */
    public function writableCities(User $user): Collection
    {
        if (Auth::user()?->isSuperAdmin === true) {
            return City::all();
        }
        $writableCities = $user->writableCities()->get();
        foreach ($this->leave->currentReplacements($user) as $replacement) {
            $absence = $replacement->absence;
            $absenceOwner = is_object($absence) ? $absence->user : null;
            if ($absenceOwner instanceof User) {
                foreach ($absenceOwner->writableCities as $city) {
                    $writableCities->push($city);
                }
            }
        }

        return $writableCities->unique();
    }

    /**
     * Liefert die Berechtigungsstufe des Benutzers für eine Gemeinde.
     *
     * @param  City|int|string  $city  Gemeinde oder Kennung.
     */
    public function permissionForCity(User $user, City|int|string $city): ?string
    {
        $resolvedCity = is_numeric($city) ? City::find($city) : $city;
        if (! $resolvedCity instanceof City) {
            return null;
        }
        $permission = $user->cities()->where('cities.id', $resolvedCity->id)->first()?->pivot->permission;

        return is_string($permission) ? $permission : 'n';
    }

    /**
     * Aktualisiert die Gemeindeberechtigungen eines Benutzers.
     *
     * @param  array<int|string, mixed>  $permissions  Berechtigungen je Gemeinde.
     */
    public function updateCityPermissions(User $user, array $permissions, ?User $actingUser = null): void
    {
        $actingUser ??= $user;

        foreach ($permissions as $cityId => $permission) {
            $permissions[$cityId] = ['permission' => $permission];
        }
        foreach ($permissions as $cityId => $permission) {
            $city = City::find($cityId);
            if ($city === null || ! $city->administeredBy($actingUser)) {
                unset($permissions[$cityId]);
            }
        }
        foreach ($user->visibleCities as $city) {
            if (! isset($permissions[$city->id])) {
                $permissions[$city->id] = ['permission' => $city->pivot->permission];
            }
        }
        foreach ($permissions as $cityId => $permission) {
            if (($permission['permission'] ?? null) == 'n') {
                unset($permissions[$cityId]);
            }
        }
        $result = $user->cities()->sync($permissions);
        if ($result['attached'] !== [] || $result['detached'] !== [] || $result['updated'] !== []) {
            app(UserCredentialRevocationService::class)->revokeDownloadGrantsForUser($user);
        }

        $sortedCities = $this->settings->get($user, 'sorted_cities', '');
        $thisPref = explode(',', is_scalar($sortedCities) ? (string) $sortedCities : '');
        if (count($thisPref) === 0) {
            /** @var array<string> $thisPref */
            $thisPref = $result['attached'];
        } else {
            foreach ($thisPref as $key => $city) {
                if (in_array((int) $city, $result['detached'], true)) {
                    unset($thisPref[$key]);
                }
            }
            /** @var array<string> $thisPref */
            $thisPref = array_merge($thisPref, $result['attached']);
        }
        $this->settings->set($user, 'sorted_cities', implode(',', $thisPref));

        $subscriptions = $this->subscriptions->relation($user)->get();
        foreach ($subscriptions as $subscription) {
            if (in_array($subscription->city_id, $result['detached'], true)) {
                $subscription->delete();
            }
        }
    }

    /**
     * Prüft, ob ein Benutzer Verwaltungsrechte für den Zielbenutzer besitzt.
     */
    public function administeredBy(User $subject, User $administrator): bool
    {
        if ($administrator->isSuperAdmin) {
            return true;
        }
        foreach ($subject->homeCities as $city) {
            if ($city->administeredBy($administrator)) {
                return true;
            }
        }

        return false;
    }
}
