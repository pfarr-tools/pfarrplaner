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

use App\Actions\Songbook\CreateSongbook;
use App\Actions\Songbook\DeleteSongbook;
use App\Actions\Songbook\UpdateSongbook;
use App\Architecture\ModuleRegistry;
use App\Events\Models\Songbook\CreatedSongbook;
use App\Events\Models\Songbook\DeletedSongbook;
use App\Events\Models\Songbook\UpdatedSongbook;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\Liturgy\Songbook;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class SongbookUnitTest extends TestCase
{
    public function test_songbook_has_songs_relationship(): void
    {
        $songbook = Songbook::factory()->create();
        $this->assertInstanceOf(BelongsToMany::class, $songbook->songs());
    }

    public function test_songbook_can_be_created_via_factory(): void
    {
        $songbook = Songbook::factory()->create();
        $this->assertCount(1, Songbook::all());
        $this->assertNotEmpty($songbook->name);
    }

    /** Created songbooks are instances of the shared application base model. */
    public function test_songbook_extends_eloquent_model(): void
    {
        $this->assertInstanceOf(Model::class, Songbook::factory()->create());
    }

    public function test_songbook_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Songbook::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Songbook::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_songbook_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateSongbook::class, app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'create')));
        $this->assertInstanceOf(UpdateSongbook::class, app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'update')));
        $this->assertInstanceOf(DeleteSongbook::class, app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'delete')));
    }

    /** The create action stores a songbook and dispatches its creation event. */
    public function test_songbook_can_be_created_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);

        /** @var CreateSongbook $createAction */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'create'));
        $songbook = $createAction->create($user, [
            'name' => 'Evangelisches Gesangbuch',
            'code' => 'EG',
        ]);

        $this->assertSame('EG', $songbook->code);
        Event::assertDispatched(CreatedSongbook::class);
    }

    /** The update action changes a songbook and dispatches its update event. */
    public function test_songbook_can_be_updated_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $songbook = Songbook::factory()->create(['name' => 'Alt']);

        /** @var UpdateSongbook $updateAction */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'update'));
        $updated = $updateAction->update($user, $songbook, [
            'name' => 'Neu',
            'code' => $songbook->code,
        ]);

        $this->assertSame('Neu', $updated->name);
        Event::assertDispatched(UpdatedSongbook::class);
    }

    /** The delete action removes a songbook and dispatches its deletion event. */
    public function test_songbook_can_be_deleted_via_action(): void
    {
        Event::fake();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $songbook = Songbook::factory()->create();

        /** @var DeleteSongbook $deleteAction */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(Songbook::class, 'delete'));
        $result = $deleteAction->delete($user, $songbook);

        $this->assertSame(true, $result);
        $this->assertCount(0, Songbook::all());
        Event::assertDispatched(DeletedSongbook::class);
    }
}
