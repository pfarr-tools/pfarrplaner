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

namespace Tests\Feature;

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\ServiceRelatedCityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Synchronisation zusätzlicher Gemeinden.
 */
class ServiceRelatedCityServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft das Hinzufügen eigener Gemeinden und den Erhalt fremder Zuordnungen.
     */
    public function test_related_cities_are_merged_without_removing_foreign_assignments(): void
    {
        $user = User::factory()->create();
        $ownCity = City::factory()->create();
        $foreignCity = City::factory()->create();
        $newCity = City::factory()->create();
        $user->cities()->attach($ownCity->id, ['permission' => 'w']);
        $service = Service::factory()->create(['city_id' => $ownCity->id]);
        $service->relatedCities()->attach([$ownCity->id, $foreignCity->id]);
        $service->refresh();
        $cities = app(ServiceRelatedCityService::class);

        $cities->syncFromIds($service, [$newCity->id], $user);
        $service->refresh();
        self::assertSame([$foreignCity->id, $newCity->id], $service->relatedCities()->pluck('cities.id')->sort()->values()->all());

        $cities->syncFromIds($service, [], $user);
        $service->refresh();
        self::assertSame([$foreignCity->id, $newCity->id], $service->relatedCities()->pluck('cities.id')->sort()->values()->all());
    }
}
