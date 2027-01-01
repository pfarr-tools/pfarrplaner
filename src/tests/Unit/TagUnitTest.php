<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
Is  * @version git: $Id$
 */

namespace Tests\Unit;

use App\Architecture\ModuleRegistry;
use App\Models\Tag;
use Tests\AbstractCrudUnitTest;

class TagUnitTest extends AbstractCrudUnitTest
{
    /** @var class-string<Tag> Model class exercised by this unit test. */
    protected $modelClass = Tag::class;

    /**
     * Verify that tags can be updated through the API without city synchronization.
     */
    public function test_update_via_api(): void
    {
        /** @var Tag $existing Tag created by the model factory. */
        $existing = $this->factory()->create();
        $this->assertTrue($this->testUser->can('update', $existing));

        $data = $this->factory()->raw();
        $apiRoute = app(ModuleRegistry::class)->definitionFor($this->modelClass)->routeName('api', 'update');
        $response = $this->actingAs($this->testUser, 'api')
            ->patchJson(route($apiRoute, $existing->id), $data);
        $response->assertStatus(200);
    }
}
