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

namespace Tests\Feature;

use App\Models\Liturgy\Block;
use App\Models\Liturgy\Item;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class LiturgyApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_read_access_can_read_liturgy_sources(): void
    {
        $service = Service::factory()->create();
        $service->liturgyBlocks()->create(['title' => 'Eröffnung', 'sortable' => 1]);
        $user = User::factory()->create();
        $user->cities()->attach($service->city_id, ['permission' => 'r']);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.liturgy.sources', ['serviceId' => $service->id]));

        $response->assertOk();
    }

    /**
     * @return void
     */
    public function test_store_block_creates_block()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.block.store', $service), [
                'title' => 'Eröffnung',
            ]);

        $response->assertOk();
        $response->assertJsonFragment(['title' => 'Eröffnung']);
        $this->assertDatabaseHas('liturgy_blocks', ['title' => 'Eröffnung', 'service_id' => $service->id]);
    }

    /**
     * @return void
     */
    public function test_store_block_requires_title()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.block.store', $service), []);

        $response->assertUnprocessable();
    }

    /**
     * @return void
     */
    public function test_store_block_requires_auth()
    {
        $service = Service::factory()->create();

        $response = $this->postJson(route('api.liturgy.block.store', $service), ['title' => 'Test']);
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_update_block_modifies_block()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Alt', 'service_id' => $service->id, 'sortable' => 1]);

        $response = $this->actingAs($user, 'api')
            ->patchJson(route('api.liturgy.block.update', $block), [
                'title' => 'Neu',
            ]);

        $response->assertOk();
        /** @var Block $savedBlock Reloaded block after the update. */
        $savedBlock = $block->fresh();
        $this->assertSame('Neu', $savedBlock->title);
    }

    /**
     * @return void
     */
    public function test_destroy_block_deletes_block()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Zu löschen', 'service_id' => $service->id, 'sortable' => 1]);
        $id = $block->id;

        $response = $this->actingAs($user, 'api')
            ->deleteJson(route('api.liturgy.block.destroy', $block));

        $response->assertOk();
        $this->assertNull(Block::find($id));
    }

    /**
     * @return void
     */
    public function test_store_item_creates_item()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 1]);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.item.store', $block), [
                'title' => 'Lied',
                'data_type' => 'song',
            ]);

        $response->assertOk();
        $response->assertJsonStructure(['item', 'focusBlock', 'focusItem']);
        $response->assertJsonPath('item.data.responsible', []);
        $this->assertDatabaseHas('liturgy_items', ['title' => 'Lied', 'liturgy_block_id' => $block->id]);
    }

    /** Reject a non-array payload before creating a liturgy item. */
    public function test_store_item_rejects_non_array_data(): void
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 1]);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.item.store', $block), [
                'title' => 'Ungültiger Eintrag',
                'data_type' => 'song',
                'data' => 'not-an-array',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('data');
        $this->assertDatabaseMissing('liturgy_items', [
            'title' => 'Ungültiger Eintrag',
            'liturgy_block_id' => $block->id,
        ]);
    }

    /**
     * @return void
     */
    public function test_store_item_requires_auth()
    {
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 1]);

        $response = $this->postJson(route('api.liturgy.item.store', $block), ['title' => 'Test', 'data_type' => 'song']);
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_destroy_item_deletes_item()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 1]);
        $item = Item::create([
            'title' => 'Item',
            'liturgy_block_id' => $block->id,
            'sortable' => 1,
            'data_type' => 'song',
        ]);
        $id = $item->id;

        $response = $this->actingAs($user, 'api')
            ->deleteJson(route('api.liturgy.item.destroy', $item));

        $response->assertOk();
        $this->assertNull(Item::find($id));
    }

    /**
     * @return void
     */
    public function test_update_item_can_clear_song_data()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 1]);
        $item = Item::create([
            'title' => 'Lied',
            'liturgy_block_id' => $block->id,
            'sortable' => 1,
            'data_type' => 'song',
        ]);
        $item->data = [
            'song' => ['id' => 123],
            'verses' => '1-2',
            'responsible' => [],
        ];
        $item->save();

        $response = $this->actingAs($user, 'api')
            ->patchJson(route('api.liturgy.item.update', $item), [
                'title' => 'Lied',
                'data_type' => 'song',
                'data' => [],
            ]);

        $response->assertOk();
        /** @var Item $savedItem Reloaded item after the update. */
        $savedItem = $item->fresh();
        $this->assertSame([], $savedItem->data);
    }

    /**
     * @return void
     */
    public function test_save_tree_state_updates_block_order()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $block = Block::create(['title' => 'Block', 'service_id' => $service->id, 'sortable' => 5]);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.tree.save', $service), [
                'blocks' => [
                    ['id' => $block->id, 'sortable' => 1, 'items' => []],
                ],
            ]);

        $response->assertOk();
        $response->assertJsonStructure(['tree']);
        /** @var Block $savedBlock Reloaded block after the tree update. */
        $savedBlock = $block->fresh();
        $this->assertSame(1, $savedBlock->sortable);
    }

    /**
     * @return void
     */
    public function test_save_tree_state_moves_items_between_blocks()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();
        $sourceBlock = Block::create(['title' => 'Quelle', 'service_id' => $service->id, 'sortable' => 0]);
        $targetBlock = Block::create(['title' => 'Ziel', 'service_id' => $service->id, 'sortable' => 1]);
        $item = Item::create([
            'title' => 'Verschobenes Element',
            'liturgy_block_id' => $sourceBlock->id,
            'sortable' => 0,
            'data_type' => 'song',
        ]);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.tree.save', $service), [
                'blocks' => [
                    ['id' => $sourceBlock->id, 'sortable' => 0, 'items' => []],
                    ['id' => $targetBlock->id, 'sortable' => 1, 'items' => [
                        ['id' => $item->id, 'sortable' => 0],
                    ]],
                ],
            ]);

        $response->assertOk();
        $this->assertDatabaseHas('liturgy_items', [
            'id' => $item->id,
            'liturgy_block_id' => $targetBlock->id,
            'sortable' => 0,
        ]);
    }

    /**
     * Allow a user with service editing permission to import template blocks.
     */
    public function test_user_with_service_edit_permission_can_import_template_blocks(): void
    {
        Permission::findOrCreate('gd-bearbeiten', 'web');
        $user = User::factory()->create();
        $user->givePermissionTo('gd-bearbeiten');

        $service = Service::factory()->create();
        $service->pastors()->attach($user->id, ['category' => 'P']);
        $template = Service::factory()->create(['date' => '1978-03-05 00:00:00']);
        $sourceBlock = Block::create([
            'title' => 'Vorlagenblock',
            'service_id' => $template->id,
            'sortable' => 1,
        ]);
        Item::create([
            'title' => 'Vorlagenelement',
            'liturgy_block_id' => $sourceBlock->id,
            'sortable' => 1,
            'data_type' => 'song',
        ]);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.tree.import', [$service, $template]));

        $response->assertOk();
        $this->assertDatabaseHas('liturgy_blocks', [
            'title' => 'Vorlagenblock',
            'service_id' => $service->id,
        ]);
        $importedBlock = Block::query()
            ->where('service_id', $service->id)
            ->where('title', 'Vorlagenblock')
            ->firstOrFail();
        $this->assertDatabaseHas('liturgy_items', [
            'title' => 'Vorlagenelement',
            'liturgy_block_id' => $importedBlock->id,
        ]);
    }

    /**
     * Keep template imports restricted to users with service editing permission.
     */
    public function test_user_without_service_edit_permission_cannot_import_template_blocks(): void
    {
        $user = User::factory()->create();
        $service = Service::factory()->create();
        $service->pastors()->attach($user->id, ['category' => 'P']);
        $template = Service::factory()->create(['date' => '1978-03-05 00:00:00']);

        $response = $this->actingAs($user, 'api')
            ->postJson(route('api.liturgy.tree.import', [$service, $template]));

        $response->assertForbidden();
        $this->assertDatabaseCount('liturgy_blocks', 0);
    }

    /**
     * @return void
     */
    public function test_sources_returns_importable_sources_for_service_id_route_parameter()
    {
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $service = Service::factory()->create();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.liturgy.sources', ['serviceId' => $service->id]));

        $response->assertOk();
        $response->assertJsonIsArray();
    }
}
