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

use App\Actions\AdConfig\CreateAdConfig;
use App\Actions\AdConfig\DeleteAdConfig;
use App\Actions\AdConfig\UpdateAdConfig;
use App\Architecture\ModuleRegistry;
use App\Events\Models\AdConfig\CreatedAdConfig;
use App\Events\Models\AdConfig\DeletedAdConfig;
use App\Events\Models\AdConfig\UpdatedAdConfig;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\Ads\AdConfig;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class AdConfigUnitTest extends TestCase
{
    private User $user;

    public function test_ad_config_can_be_created_via_factory(): void
    {
        $config = AdConfig::factory()->create();
        $this->assertCount(1, AdConfig::all());
    }

    public function test_ad_config_extends_eloquent_model(): void
    {
        $parents = class_parents(AdConfig::class);
        self::assertIsArray($parents);
        self::assertContains(Model::class, $parents);
    }

    public function test_ad_config_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(AdConfig::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(AdConfig::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_ad_config_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateAdConfig::class, app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'create')));
        $this->assertInstanceOf(UpdateAdConfig::class, app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'update')));
        $this->assertInstanceOf(DeleteAdConfig::class, app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'delete')));
    }

    public function test_ad_config_can_be_created_via_action(): void
    {
        Event::fake();

        $service = Service::factory()->create();
        /** @var CreateAdConfig $createAction */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'create'));
        $config = $createAction->create($this->user, $service, [
            'service_id' => $service->id,
            'slug' => 'gemeindebrief',
            'offset' => 10,
            'ad_text' => 'Hinweis',
        ]);

        $this->assertSame('gemeindebrief', $config->slug);
        $this->assertCount(1, AdConfig::all());
        Event::assertDispatched(CreatedAdConfig::class);
    }

    public function test_ad_config_can_be_updated_via_action(): void
    {
        Event::fake();

        $config = AdConfig::factory()->create();
        /** @var UpdateAdConfig $updateAction */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'update'));
        $updated = $updateAction->update($this->user, $config, [
            'service_id' => $config->service_id,
            'slug' => 'homepage',
            'offset' => 3,
            'ad_text' => 'Neu',
        ]);

        $this->assertSame('homepage', $updated->slug);
        Event::assertDispatched(UpdatedAdConfig::class);
    }

    public function test_ad_config_can_be_deleted_via_action(): void
    {
        Event::fake();

        $config = AdConfig::factory()->create();
        /** @var DeleteAdConfig $deleteAction */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(AdConfig::class, 'delete'));
        $result = $deleteAction->delete($this->user, $config);

        $this->assertTrue($result);
        $this->assertCount(0, AdConfig::all());
        Event::assertDispatched(DeletedAdConfig::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
