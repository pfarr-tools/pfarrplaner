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

use App\Actions\Funeral\CreateFuneral;
use App\Actions\Funeral\DeleteFuneral;
use App\Actions\Funeral\UpdateFuneral;
use App\Events\Models\Funeral\CreatedFuneral;
use App\Events\Models\Funeral\DeletedFuneral;
use App\Events\Models\Funeral\UpdatedFuneral;
use App\Http\Controllers\AbstractCRUDController;
use App\Models\AbstractModel;
use App\Models\People\User;
use App\Models\Rites\Funeral;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class FuneralUnitTest extends TestCase
{
    public function test_funeral_has_service_relationship(): void
    {
        $funeral = Funeral::factory()->create();
        $this->assertInstanceOf(BelongsTo::class, $funeral->service());
    }

    public function test_funeral_can_be_created_via_factory(): void
    {
        $funeral = Funeral::factory()->create();
        $this->assertCount(1, Funeral::all());
        $this->assertNotNull($funeral->service_id);
    }

    public function test_funeral_extends_abstract_model(): void
    {
        $parents = class_parents(Funeral::class);
        $this->assertContains(AbstractModel::class, is_array($parents) ? $parents : []);
    }

    public function test_funeral_controller_class_exists(): void
    {
        $this->assertTrue(is_subclass_of(Funeral::controllerClass(), AbstractCRUDController::class));
    }

    public function test_funeral_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateFuneral::class, app(Funeral::getContractName('create')));
        $this->assertInstanceOf(UpdateFuneral::class, app(Funeral::getContractName('update')));
        $this->assertInstanceOf(DeleteFuneral::class, app(Funeral::getContractName('delete')));
    }

    public function test_funeral_can_be_created_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();

        /** @var CreateFuneral $createAction Aufgelöste Erzeugungs-Aktion der Beerdigung. */
        $createAction = app(Funeral::getContractName('create'));
        $funeral = $createAction->create($user, ['service' => $service->id]);

        $this->assertInstanceOf(Funeral::class, $funeral);
        $this->assertSame($service->id, $funeral->service_id);
        Event::assertDispatched(CreatedFuneral::class);
    }

    public function test_funeral_can_be_updated_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $funeral = Funeral::factory()->create();

        /** @var UpdateFuneral $updateAction Aufgelöste Änderungs-Aktion der Beerdigung. */
        $updateAction = app(Funeral::getContractName('update'));
        $updated = $updateAction->update($user, $funeral, [
            'buried_name' => 'Karl Otto',
            'service_id' => $funeral->service_id,
        ]);

        $this->assertSame('Karl Otto', $updated->buried_name);
        Event::assertDispatched(UpdatedFuneral::class);
    }

    public function test_funeral_can_be_deleted_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $funeral = Funeral::factory()->create();

        /** @var DeleteFuneral $deleteAction Aufgelöste Lösch-Aktion der Beerdigung. */
        $deleteAction = app(Funeral::getContractName('delete'));
        $result = $deleteAction->delete($user, $funeral);

        $this->assertTrue($result);
        $this->assertCount(0, Funeral::all());
        Event::assertDispatched(DeletedFuneral::class);
    }
}
