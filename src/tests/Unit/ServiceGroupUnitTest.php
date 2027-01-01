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

use App\Actions\ServiceGroup\CreateServiceGroup;
use App\Actions\ServiceGroup\DeleteServiceGroup;
use App\Actions\ServiceGroup\UpdateServiceGroup;
use App\Architecture\ModuleRegistry;
use App\Contracts\ServiceGroup\CreatesServiceGroups;
use App\Contracts\ServiceGroup\DeletesServiceGroups;
use App\Contracts\ServiceGroup\UpdatesServiceGroups;
use App\Events\Models\ServiceGroup\CreatedServiceGroup;
use App\Events\Models\ServiceGroup\DeletedServiceGroup;
use App\Events\Models\ServiceGroup\UpdatedServiceGroup;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\People\User;
use App\Models\ServiceGroup;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ServiceGroupUnitTest extends TestCase
{
    private User $user;

    public function test_service_group_can_be_created_via_factory(): void
    {
        $group = ServiceGroup::factory()->create();
        $this->assertCount(1, ServiceGroup::all());
    }

    public function test_service_group_extends_eloquent_model(): void
    {
        $this->assertSame(Model::class, get_parent_class(ServiceGroup::class));
    }

    public function test_service_group_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(ServiceGroup::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(ServiceGroup::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_service_group_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateServiceGroup::class, app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'create')));
        $this->assertInstanceOf(UpdateServiceGroup::class, app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'update')));
        $this->assertInstanceOf(DeleteServiceGroup::class, app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'delete')));
    }

    public function test_service_group_can_be_created_via_action(): void
    {
        Event::fake();

        /** @var CreatesServiceGroups $creator */
        $creator = app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'create'));
        $group = $creator->create($this->user, ['name' => 'Musikteam']);

        $this->assertSame('Musikteam', $group->name);
        $this->assertCount(1, ServiceGroup::all());
        Event::assertDispatched(CreatedServiceGroup::class);
    }

    public function test_service_group_can_be_updated_via_action(): void
    {
        Event::fake();

        $group = ServiceGroup::factory()->create(['name' => 'Alt']);
        /** @var UpdatesServiceGroups $updater */
        $updater = app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'update'));
        $updated = $updater->update($this->user, $group, ['name' => 'Neu']);

        $this->assertSame('Neu', $updated->name);
        Event::assertDispatched(UpdatedServiceGroup::class);
    }

    public function test_service_group_can_be_deleted_via_action(): void
    {
        Event::fake();

        $group = ServiceGroup::factory()->create();
        /** @var DeletesServiceGroups $deleter */
        $deleter = app(app(ModuleRegistry::class)->requireContractFor(ServiceGroup::class, 'delete'));
        $result = $deleter->delete($this->user, $group);

        $this->assertTrue($result);
        $this->assertCount(0, ServiceGroup::all());
        Event::assertDispatched(DeletedServiceGroup::class);
    }

    public function test_create_if_missing_reuses_existing_group(): void
    {
        $group = ServiceGroup::factory()->create(['name' => 'Lektor:innen']);

        $ids = ServiceGroup::createIfMissing(['Lektor:innen', $group->id]);

        $this->assertSame([$group->id, $group->id], $ids);
        $this->assertCount(1, ServiceGroup::all());
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
