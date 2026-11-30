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
use App\Events\Models\Replacement\CreatedReplacement;
use App\Events\Models\Replacement\DeletedReplacement;
use App\Events\Models\Replacement\UpdatedReplacement;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\AbstractModel;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use Carbon\Carbon;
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

    public function test_replacement_extends_abstract_model(): void
    {
        $parents = class_parents(Replacement::class);
        self::assertIsArray($parents);
        self::assertContains(AbstractModel::class, $parents);
    }

    public function test_replacement_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of(Replacement::controllerClass(), AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of(Replacement::apiControllerClass(), AbstractApiCRUDController::class));
    }

    public function test_replacement_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateReplacement::class, app(Replacement::getContractName('create')));
        $this->assertInstanceOf(UpdateReplacement::class, app(Replacement::getContractName('update')));
        $this->assertInstanceOf(DeleteReplacement::class, app(Replacement::getContractName('delete')));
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
        $createAction = app(Replacement::getContractName('create'));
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
        $updateAction = app(Replacement::getContractName('update'));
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
        $deleteAction = app(Replacement::getContractName('delete'));
        $result = $deleteAction->delete($user, $replacement);

        $this->assertTrue($result);
        $this->assertCount(0, Replacement::all());
        Event::assertDispatched(DeletedReplacement::class);
    }
}
