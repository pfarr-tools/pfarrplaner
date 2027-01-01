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
use App\Models\Ads\AdChannel;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Tests\AbstractCrudUnitTest;

class AdChannelUnitTest extends AbstractCrudUnitTest
{
    /** @var class-string<Model> */
    protected $modelClass = AdChannel::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /** Override: sync the AdChannel's city, not the AdChannel itself */
    public function test_update_via_api()
    {
        /** @var AdChannel $existing */
        $existing = $this->factory()->create();
        $this->testUser->adminCities()->sync([$existing->city_id]);
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->factory()->raw();
        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'update');
        $response = $this->actingAs($this->testUser, 'api')
            ->patchJson(route($apiRoute, $existing->id), $data);
        $response->assertStatus(200);
    }

    /** Override: sync the AdChannel's city before delete */
    public function test_delete_via_api()
    {
        /** @var AdChannel $existing */
        $existing = $this->factory()->create();
        $this->testUser->adminCities()->sync([$existing->city_id]);
        $this->assertTrue($this->testUser->can('delete', $existing));

        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'destroy');
        $response = $this->actingAs($this->testUser, 'api')
            ->delete(route($apiRoute, $existing->id));
        $response->assertStatus(200);
        $this->assertEquals(0, ($this->modelClass)::count());
    }
}
