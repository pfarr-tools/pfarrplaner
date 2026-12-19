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

use App\Models\People\User;
use App\Models\Rites\Baptism;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BaptismFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    public function test_editor_loads(): void
    {
        $baptism = Baptism::factory()->create();
        $this->actingAs($this->user)
            ->get(route('baptisms.edit', $baptism->id))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Rites/BaptismEditor'));
    }

    public function test_editor_loads_service_options_with_all_required_relations(): void
    {
        $baptismalService = Service::factory()->create([
            'date' => now()->addWeek(),
            'baptism' => 1,
        ]);
        $this->user->cities()->attach($baptismalService->city_id, ['permission' => 'w']);
        $otherService = Service::factory()->create([
            'date' => now()->addDays(2),
            'baptism' => 0,
        ]);
        $this->user->cities()->attach($otherService->city_id, ['permission' => 'w']);
        $baptism = Baptism::factory()->create([
            'city_id' => $baptismalService->city_id,
            'service_id' => $baptismalService->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('baptisms.edit', $baptism->id))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Rites/BaptismEditor')
                ->has('services', 2));
    }

    public function test_create_redirects_to_editor(): void
    {
        $this->actingAs($this->user)
            ->get(route('baptisms.create'))
            ->assertRedirectContains('/baptisms/');

        $this->assertCount(1, Baptism::all());
    }
}
