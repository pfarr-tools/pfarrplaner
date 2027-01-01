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

use App\Actions\Baptism\CreateBaptism;
use App\Actions\Baptism\DeleteBaptism;
use App\Actions\Baptism\UpdateBaptism;
use App\Architecture\ModuleRegistry;
use App\Events\Models\Baptism\CreatedBaptism;
use App\Events\Models\Baptism\DeletedBaptism;
use App\Events\Models\Baptism\UpdatedBaptism;
use App\Http\Controllers\AbstractCRUDController;
use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BaptismUnitTest extends TestCase
{
    public function test_baptism_has_service_relationship(): void
    {
        $baptism = Baptism::factory()->create();
        $this->assertInstanceOf(BelongsTo::class, $baptism->service());
    }

    public function test_baptism_can_be_created_via_factory(): void
    {
        $baptism = Baptism::factory()->create();
        $this->assertCount(1, Baptism::all());
        $this->assertNotNull($baptism->service_id);
    }

    public function test_baptism_extends_eloquent_model(): void
    {
        $parents = class_parents(Baptism::class);
        $this->assertIsArray($parents);
        $this->assertContains(Model::class, $parents);
    }

    public function test_baptism_controller_class_exists(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Baptism::class)->webController, AbstractCRUDController::class));
    }

    public function test_baptism_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateBaptism::class, app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'create')));
        $this->assertInstanceOf(UpdateBaptism::class, app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'update')));
        $this->assertInstanceOf(DeleteBaptism::class, app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'delete')));
    }

    public function test_baptism_can_be_created_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);

        /** @var CreateBaptism $createAction */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'create'));
        $baptism = $createAction->create($user, []);

        $this->assertInstanceOf(Baptism::class, $baptism);
        Event::assertDispatched(CreatedBaptism::class);
    }

    public function test_baptism_can_be_updated_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $baptism = Baptism::factory()->create();

        /** @var UpdateBaptism $updateAction */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'update'));
        $updated = $updateAction->update($user, $baptism, [
            'candidate_name' => 'Neuer Name',
            'city_id' => $baptism->city_id,
            'service_id' => $baptism->service_id,
        ]);

        $this->assertSame('Neuer Name', $updated->candidate_name);
        Event::assertDispatched(UpdatedBaptism::class);
    }

    public function test_baptism_can_be_deleted_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $baptism = Baptism::factory()->create();

        /** @var DeleteBaptism $deleteAction */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(Baptism::class, 'delete'));
        $result = $deleteAction->delete($user, $baptism);

        $this->assertTrue($result);
        $this->assertCount(0, Baptism::all());
        Event::assertDispatched(DeletedBaptism::class);
    }
}
