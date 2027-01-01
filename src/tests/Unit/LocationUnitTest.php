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

namespace Tests\Unit;

use App\Architecture\ModuleRegistry;
use App\Models\Location;
use App\Services\RoleService;
use Tests\AbstractCrudUnitTest;

class LocationUnitTest extends AbstractCrudUnitTest
{
    protected $modelClass = Location::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->testUser->assignRole(RoleService::ROLE_ADMIN);
    }

    /** Override: sync the Location's city for update permission */
    public function test_update_via_api()
    {
        $existing = $this->factory()->create();
        self::assertInstanceOf(Location::class, $existing);
        $cityId = $existing->getAttribute('city_id');
        self::assertIsInt($cityId);
        $this->testUser->adminCities()->sync([$cityId]);
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->factory()->raw();
        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'update');
        $response = $this->actingAs($this->testUser, 'api')
            ->patchJson(route($apiRoute, $existing->id), $data);
        $response->assertStatus(200);
    }

    /** Override: sync the Location's city for delete permission */
    public function test_delete_via_api()
    {
        $existing = $this->factory()->create();
        self::assertInstanceOf(Location::class, $existing);
        $cityId = $existing->getAttribute('city_id');
        self::assertIsInt($cityId);
        $this->testUser->adminCities()->sync([$cityId]);
        $this->assertTrue($this->testUser->can('delete', $existing));

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'destroy');
        $response = $this->actingAs($this->testUser, 'api')
            ->delete(route($apiRoute, $existing->id));
        $response->assertStatus(200);
        $this->assertEquals(0, ($this->modelClass)::count());
    }
}
