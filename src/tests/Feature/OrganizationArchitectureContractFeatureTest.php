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

use App\Http\Controllers\CalendarConnectionController;
use App\Http\Controllers\GoogleApiController;
use App\Models\District;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use App\Policies\ParishPolicy;
use App\Policies\ServicePolicy;
use App\Policies\StreetRangePolicy;
use App\Services\OrganizationBackfillService;
use App\Services\OrganizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

/**
 * Prüft die in ADR 001 dokumentierten Code- und Schemazusagen gegen den Bestand.
 */
class OrganizationArchitectureContractFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Die dokumentierten #336-Schattenmodelle müssen mit allen genannten Spalten existieren.
     */
    public function test_documented_shadow_schema_matches_database(): void
    {
        $expected = [
            'organizations' => [
                'id', 'uuid', 'type', 'name', 'legal_name', 'valid_from', 'valid_to',
                'successor_organization_id', 'legacy_city_id', 'created_at', 'updated_at',
            ],
            'organization_relations' => [
                'id', 'parent_organization_id', 'child_organization_id', 'relation_type',
                'valid_from', 'valid_to', 'created_at', 'updated_at',
            ],
            'districts' => [
                'id', 'uuid', 'type', 'name', 'valid_from', 'valid_to', 'legacy_parish_id',
                'created_at', 'updated_at',
            ],
            'district_organization' => [
                'id', 'district_id', 'organization_id', 'role', 'valid_from', 'valid_to',
                'created_at', 'updated_at',
            ],
            'organization_user' => [
                'id', 'organization_id', 'user_id', 'role', 'valid_from', 'valid_to',
                'created_at', 'updated_at',
            ],
            'district_user' => [
                'id', 'district_id', 'user_id', 'role', 'valid_from', 'valid_to',
                'created_at', 'updated_at',
            ],
        ];

        foreach ($expected as $table => $columns) {
            self::assertTrue(Schema::hasTable($table), 'Fehlende Tabelle: '.$table);
            self::assertTrue(Schema::hasColumns($table, $columns), 'Fehlende Spalten in '.$table);
        }

        self::assertFalse(Schema::hasColumn('organizations', 'status'));
        self::assertFalse(Schema::hasColumn('districts', 'successor_district_id'));
        self::assertFalse(Schema::hasTable('buildings'));
        self::assertFalse(Schema::hasTable('building_revisions'));
        self::assertFalse(Schema::hasTable('building_organization'));
        self::assertFalse(Schema::hasTable('district_parish'));
        self::assertFalse(Schema::hasTable('organization_integrations'));
        self::assertFalse(Schema::hasTable('calendar_connection_organization'));
        self::assertFalse(Schema::hasTable('calendar_entry_organization'));
        self::assertFalse(Schema::hasColumn('locations', 'organization_id'));
        self::assertFalse(Schema::hasColumn('locations', 'building_id'));
    }

    /**
     * Die dokumentierten Kalenderreferenzen sind mehrwertige Pivots und Filterlisten.
     */
    public function test_documented_calendar_references_are_multi_valued(): void
    {
        self::assertTrue(Schema::hasColumns('calendar_connection_city', [
            'calendar_connection_id', 'city_id', 'connection_type',
        ]));
        self::assertTrue(Schema::hasColumns('calendar_entry_city', [
            'calendar_entry_id', 'city_id',
        ]));
        self::assertTrue(Schema::hasColumns('calendar_entry_location', [
            'calendar_entry_id', 'location_id',
        ]));
        self::assertTrue(Schema::hasColumn('calendar_definitions', 'filters'));
        self::assertFalse(Schema::hasColumn('calendar_connection_city', 'organization_id'));
        self::assertFalse(Schema::hasColumn('calendar_entry_city', 'organization_id'));
        self::assertFalse(Schema::hasColumn('calendar_entry_location', 'building_id'));
    }

    /**
     * Die in der ADR genannten Modelle, Services, Policies und Controller müssen existieren.
     */
    public function test_documented_classes_and_methods_exist(): void
    {
        $this->assertMethodExists(Organization::class, 'forCity');
        $this->assertMethodExists(Organization::class, 'scopeActiveAt');
        $this->assertMethodExists(District::class, 'scopeActiveAt');
        $this->assertMethodExists(OrganizationService::class, 'assign');
        $this->assertMethodExists(OrganizationService::class, 'activeUsers');
        $this->assertMethodExists(OrganizationService::class, 'merge');
        $this->assertMethodExists(OrganizationBackfillService::class, 'backfill');

        $this->assertMethodExists(CalendarConnectionController::class, 'store');
        $this->assertMethodExists(CalendarConnectionController::class, 'update');
        $this->assertMethodExists(CalendarConnectionController::class, 'destroy');
        $this->assertMethodExists(GoogleApiController::class, 'auth');
        $this->assertMethodExists(ParishPolicy::class, 'update');
        $this->assertMethodExists(StreetRangePolicy::class, 'update');
        $this->assertMethodExists(ServicePolicy::class, 'update');

        self::assertFalse(class_exists('App\\Http\\Controllers\\CalendarDefinitionController'));
        self::assertDirectoryDoesNotExist(app_path('Actions/Calendar'));

        $organization = new Organization;
        self::assertNotContains('status', $organization->getFillable());
        self::assertFalse(Schema::hasColumn('organizations', 'status'));

        $parish = new Parish;
        self::assertNotContains('district_id', $parish->getFillable());
        self::assertNotContains('organization_id', $parish->getFillable());

        $location = new Location;
        self::assertNotContains('organization_id', $location->getFillable());
        self::assertNotContains('building_id', $location->getFillable());
    }

    /**
     * Die dokumentierten Kalenderrouten verweisen auf den inline verwalteten Controller.
     */
    public function test_documented_calendar_routes_match_controller(): void
    {
        foreach ([
            'calendarConnection.create',
            'calendarConnection.store',
            'calendarConnection.edit',
            'calendarConnection.update',
            'calendarConnection.destroy',
        ] as $routeName) {
            self::assertTrue(Route::has($routeName), 'Fehlende Route: '.$routeName);
        }

        $route = Route::getRoutes()->getByName('calendarConnection.store');
        self::assertNotNull($route);
        self::assertStringContainsString(CalendarConnectionController::class, (string) $route->getActionName());
        self::assertStringNotContainsString('CalendarDefinitionController', (string) $route->getActionName());

        $source = file_get_contents(app_path('Http/Controllers/CalendarConnectionController.php'));
        self::assertIsString($source);
        self::assertStringContainsString('CalendarDefinition::query()->create(', $source);
        self::assertStringContainsString('$definition->update([', $source);
        self::assertStringContainsString("'cities' => \$cityFilters", $source);
    }

    /**
     * Die Modulmetadaten enthalten Vue-Pfade, aber weder Controller/Routen/Aktionen noch Vue-Komponenten.
     */
    public function test_documented_organization_module_metadata_has_no_runtime_implementation(): void
    {
        self::assertNull(config('model_modules.organization.web_controller'));
        self::assertNull(config('model_modules.organization.api_controller'));
        self::assertSame([], config('model_modules.organization.actions'));
        self::assertSame([], config('model_modules.organization.routes.web'));
        self::assertSame([], config('model_modules.organization.routes.api'));
        self::assertSame('Admin/Organization/Index', config('model_modules.organization.vue.index'));
        self::assertSame('Admin/Organization/Editor', config('model_modules.organization.vue.editor'));

        self::assertNull(config('model_modules.district.web_controller'));
        self::assertNull(config('model_modules.district.api_controller'));
        self::assertSame([], config('model_modules.district.actions'));
        self::assertSame([], config('model_modules.district.routes.web'));
        self::assertSame([], config('model_modules.district.routes.api'));
        self::assertSame('Admin/District/Index', config('model_modules.district.vue.index'));
        self::assertSame('Admin/District/Editor', config('model_modules.district.vue.editor'));

        self::assertFalse(class_exists('App\\Http\\Controllers\\OrganizationController'));
        self::assertFalse(class_exists('App\\Http\\Controllers\\Api\\OrganizationController'));
        self::assertFalse(class_exists('App\\Http\\Controllers\\DistrictController'));
        self::assertFalse(class_exists('App\\Http\\Controllers\\Api\\DistrictController'));
        self::assertDirectoryDoesNotExist(resource_path('js/Pages/Admin/Organization'));
        self::assertDirectoryDoesNotExist(resource_path('js/Pages/Admin/District'));
    }

    /**
     * Der Backfill bildet city_user derzeit pauschal auf member ab; die ADR benennt diesen Stand.
     */
    public function test_backfill_currently_maps_all_city_permissions_to_member(): void
    {
        $city = City::factory()->createOne();
        $writer = User::factory()->createOne();
        $writer->cities()->attach($city->id, ['permission' => 'w']);

        app(OrganizationBackfillService::class)->backfill();

        $organization = Organization::forCity($city);
        self::assertNotNull($organization);
        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $organization->id,
            'user_id' => $writer->id,
            'role' => 'member',
        ]);
        $this->assertDatabaseMissing('organization_user', [
            'organization_id' => $organization->id,
            'user_id' => $writer->id,
            'role' => 'editor',
        ]);
    }

    /**
     * Der aktuelle Geheimnisschutz beruht auf $hidden und CityResource, nicht auf Verschlüsselung.
     */
    public function test_documented_current_secret_protection_matches_city_model(): void
    {
        $hidden = (new ReflectionClass(City::class))->getProperty('hidden')->getDefaultValue();
        self::assertIsArray($hidden);
        foreach ([
            'google_auth_code',
            'google_access_token',
            'google_refresh_token',
            'communiapp_token',
            'konfiapp_apikey',
            'op_customer_key',
            'op_customer_token',
        ] as $secret) {
            self::assertContains($secret, $hidden, 'Geheimnis fehlt in City::$hidden: '.$secret);
        }

        $resource = file_get_contents(app_path('Http/Resources/CityResource.php'));
        self::assertIsString($resource);
        foreach ([
            'google_auth_code',
            'google_access_token',
            'google_refresh_token',
            'communiapp_token',
            'konfiapp_apikey',
            'op_customer_key',
            'op_customer_token',
        ] as $secret) {
            self::assertStringNotContainsString("'".$secret."' =>", $resource);
        }
        self::assertStringContainsString("'hasGoogleToken' =>", $resource);
        self::assertStringContainsString("'hasKonfiAppKey' =>", $resource);
        self::assertStringContainsString("'hasCommuniAppToken' =>", $resource);
    }

    /**
     * Prüft, dass eine Methode an einer Klasse vorhanden ist.
     *
     * @param  class-string  $class  Zu prüfende Klasse.
     * @param  string  $method  Erwartete Methode.
     */
    private function assertMethodExists(string $class, string $method): void
    {
        self::assertTrue(
            (new ReflectionClass($class))->hasMethod($method),
            $class.'::'.$method.' fehlt.'
        );
    }
}
