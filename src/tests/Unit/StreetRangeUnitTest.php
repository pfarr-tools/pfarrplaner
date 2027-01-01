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

use App\Actions\StreetRange\CreateStreetRange;
use App\Actions\StreetRange\DeleteStreetRange;
use App\Actions\StreetRange\UpdateStreetRange;
use App\Architecture\ModuleRegistry;
use App\Events\Models\StreetRange\CreatedStreetRange;
use App\Events\Models\StreetRange\DeletedStreetRange;
use App\Events\Models\StreetRange\UpdatedStreetRange;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\StreetRange;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use ReflectionClass;
use Tests\TestCase;

class StreetRangeUnitTest extends TestCase
{
    private User $user;

    public function test_street_range_can_be_created_via_factory(): void
    {
        $streetRange = StreetRange::factory()->create();
        $this->assertCount(1, StreetRange::all());
    }

    public function test_street_range_extends_eloquent_model(): void
    {
        $this->assertTrue((new ReflectionClass(StreetRange::class))->isSubclassOf(Model::class));
    }

    public function test_street_range_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(StreetRange::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(StreetRange::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_street_range_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateStreetRange::class, app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'create')));
        $this->assertInstanceOf(UpdateStreetRange::class, app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'update')));
        $this->assertInstanceOf(DeleteStreetRange::class, app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'delete')));
    }

    public function test_street_range_can_be_created_via_action(): void
    {
        Event::fake();

        $parish = Parish::factory()->createOne();
        /** @var CreateStreetRange $createAction Über den Vertrag aufgelöste Erzeugungsaktion. */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'create'));
        $streetRange = $createAction->create($this->user, $parish, [
            'parish_id' => $parish->id,
            'name' => 'Hauptstraße',
            'odd_start' => 1,
            'odd_end' => 9,
            'even_start' => 2,
            'even_end' => 10,
        ]);

        $this->assertSame('Hauptstraße', $streetRange->name);
        $this->assertCount(1, StreetRange::all());
        Event::assertDispatched(CreatedStreetRange::class);
    }

    public function test_street_range_can_be_updated_via_action(): void
    {
        Event::fake();

        $streetRange = StreetRange::factory()->createOne();
        /** @var UpdateStreetRange $updateAction Über den Vertrag aufgelöste Änderungsaktion. */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'update'));
        $updated = $updateAction->update($this->user, $streetRange, [
            'name' => 'Bahnhofstraße',
            'odd_start' => 11,
            'odd_end' => 21,
            'even_start' => 12,
            'even_end' => 22,
        ]);

        $this->assertSame('Bahnhofstraße', $updated->name);
        Event::assertDispatched(UpdatedStreetRange::class);
    }

    public function test_street_range_can_be_deleted_via_action(): void
    {
        Event::fake();

        $streetRange = StreetRange::factory()->createOne();
        /** @var DeleteStreetRange $deleteAction Über den Vertrag aufgelöste Löschaktion. */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(StreetRange::class, 'delete'));
        $result = $deleteAction->delete($this->user, $streetRange);

        $this->assertTrue($result);
        $this->assertCount(0, StreetRange::all());
        Event::assertDispatched(DeletedStreetRange::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
