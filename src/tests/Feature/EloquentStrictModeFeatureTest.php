<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Feature;

use App\Models\People\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Verify Eloquent strict behavior is active in the testing environment. */
class EloquentStrictModeFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Strict mode enables missing-attribute, discarded-attribute, and lazy-load prevention. */
    public function test_strict_model_options_are_enabled(): void
    {
        self::assertTrue(Model::preventsLazyLoading());
        self::assertTrue(Model::preventsSilentlyDiscardingAttributes());
        self::assertTrue(Model::preventsAccessingMissingAttributes());
    }

    /** A freshly created factory model can authenticate through normal requests in strict mode. */
    public function test_factory_user_can_authenticate_with_strict_missing_attribute_checks(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk();
    }

    /** Loading a relation that was not eager loaded is rejected in strict mode. */
    public function test_lazy_loading_a_city_relation_is_rejected(): void
    {
        $users = User::factory()->count(2)->create();
        $loadedUsers = User::query()->whereKey($users->modelKeys())->get();
        $user = $loadedUsers->firstOrFail();

        $this->expectException(LazyLoadingViolationException::class);

        self::assertCount(0, $user->cities);
    }
}
