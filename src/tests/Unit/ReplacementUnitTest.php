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

use App\Actions\Replacement\CreateReplacement;
use App\Actions\Replacement\DeleteReplacement;
use App\Actions\Replacement\UpdateReplacement;
use App\Architecture\ModuleRegistry;
use App\Events\Models\Replacement\CreatedReplacement;
use App\Events\Models\Replacement\DeletedReplacement;
use App\Events\Models\Replacement\UpdatedReplacement;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ReplacementUnitTest extends TestCase
{
    public function test_replacement_can_be_created_via_factory(): void
    {
        $replacement = Replacement::factory()->create();
        $this->assertCount(1, Replacement::all());
    }

    public function test_replacement_extends_eloquent_model(): void
    {
        $parents = class_parents(Replacement::class);
        self::assertIsArray($parents);
        self::assertContains(Model::class, $parents);
    }

    public function test_replacement_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Replacement::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Replacement::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_replacement_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateReplacement::class, app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'create')));
        $this->assertInstanceOf(UpdateReplacement::class, app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'update')));
        $this->assertInstanceOf(DeleteReplacement::class, app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'delete')));
    }

    public function test_replacement_has_absence_relationship(): void
    {
        $replacement = Replacement::factory()->create();
        $this->assertInstanceOf(BelongsTo::class, $replacement->absence());
    }

    public function test_replacement_can_be_created_via_action(): void
    {
        Event::fake();

        $absence = Absence::factory()->create();
        $user = $absence->user;
        self::assertNotNull($user);
        /** @var CreateReplacement $createAction */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'create'));
        $replacement = $createAction->create($user, $absence, [
            'absence_id' => $absence->id,
            'from' => now(),
            'to' => now()->addDay(),
            'users' => [],
        ]);

        $this->assertSame($absence->id, $replacement->absence_id);
        Event::assertDispatched(CreatedReplacement::class);
    }

    public function test_replacement_can_be_updated_via_action(): void
    {
        Event::fake();

        $replacement = Replacement::factory()->create();
        $absence = $replacement->absence;
        self::assertNotNull($absence);
        $user = $absence->user;
        self::assertNotNull($user);
        /** @var UpdateReplacement $updateAction */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'update'));
        $updated = $updateAction->update($user, $replacement, [
            'from' => now()->addDays(2),
            'to' => now()->addDays(3),
            'pool_id' => null,
            'users' => [],
        ]);

        /** @var Carbon $from */
        $from = $updated->from;
        $this->assertTrue($from->isToday() || $from->isFuture());
        Event::assertDispatched(UpdatedReplacement::class);
    }

    public function test_replacement_can_be_deleted_via_action(): void
    {
        Event::fake();

        $replacement = Replacement::factory()->create();
        $absence = $replacement->absence;
        self::assertNotNull($absence);
        $user = $absence->user;
        self::assertNotNull($user);
        /** @var DeleteReplacement $deleteAction */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'delete'));
        $result = $deleteAction->delete($user, $replacement);

        $this->assertTrue($result);
        $this->assertCount(0, Replacement::all());
        Event::assertDispatched(DeletedReplacement::class);
    }
}
