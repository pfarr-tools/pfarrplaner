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

use App\Models\AbstractModel;
use App\Models\Leave\Pool;
use App\Services\RoleService;
use Tests\AbstractModelUnitTest;

class PoolUnitTest extends AbstractModelUnitTest
{
    /** @var class-string<AbstractModel> */
    protected $modelClass = Pool::class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testUser->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    /** Override: Pool policy uses role checks, no city sync needed */
    public function test_update_via_api()
    {
        /** @var Pool $existing */
        $existing = $this->factory()->create();
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->factory()->raw();
        $apiRoute = 'api.'.($this->modelClass)::singularKey().'.update';
        $response = $this->actingAs($this->testUser, 'api')
            ->patchJson(route($apiRoute, $existing->id), $data);
        $response->assertStatus(200);
    }

    /** Override: Pool policy uses role checks, no city sync needed */
    public function test_delete_via_api()
    {
        /** @var Pool $existing */
        $existing = $this->factory()->create();
        $this->assertTrue($this->testUser->can('delete', $existing));

        $apiRoute = 'api.'.($this->modelClass)::singularKey().'.destroy';
        $response = $this->actingAs($this->testUser, 'api')
            ->delete(route($apiRoute, $existing->id));
        $response->assertStatus(200);
        $this->assertEquals(0, ($this->modelClass)::count());
    }
}
