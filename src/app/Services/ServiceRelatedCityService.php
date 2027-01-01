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
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Synchronisiert zusätzliche Gemeinden eines Gottesdienstes unter Erhalt
 * bestehender Zuordnungen außerhalb der eigenen Verwaltung.
 */
class ServiceRelatedCityService
{
    /**
     * Synchronisiert zusätzliche Gemeinden aus einem HTTP-Request.
     */
    public function syncFromRequest(Service $service, Request $request): void
    {
        $cityIds = $request->input('related_cities', []);
        if (! is_array($cityIds)) {
            return;
        }
        $actor = Auth::user();
        if (! $actor instanceof User) {
            return;
        }
        /** @var list<int|string> $relatedCities */
        $relatedCities = array_values(array_filter(
            $cityIds,
            static fn (mixed $value): bool => is_int($value) || is_string($value),
        ));
        $this->syncFromIds($service, $relatedCities, $actor);
    }

    /**
     * Synchronisiert zusätzliche Gemeinden und bewahrt bestehende Zuordnungen außerhalb der eigenen Verwaltung.
     *
     * @param  list<int|string>  $cityIds  Gewünschte Gemeinde-IDs.
     * @param  User  $actor  Handelnder Benutzer.
     */
    public function syncFromIds(Service $service, array $cityIds, User $actor): void
    {
        $userCityIds = $actor->cities->pluck('id');
        $existing = $service->relatedCities->pluck('id');
        $result = $existing->filter(function (mixed $item) use ($cityIds, $userCityIds): bool {
            if (! $userCityIds->contains($item)) {
                return true;
            }
            $cityIdStrings = array_map(
                static fn (mixed $value): string => is_scalar($value) ? (string) $value : '',
                $cityIds,
            );

            return is_scalar($item) && in_array((string) $item, $cityIdStrings, true);
        });
        foreach ($cityIds as $cityId) {
            if (! $result->contains($cityId)) {
                $result->push($cityId);
            }
        }
        $service->relatedCities()->sync($result);
    }
}
