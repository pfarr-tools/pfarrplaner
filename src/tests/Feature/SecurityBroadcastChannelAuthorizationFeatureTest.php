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
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Verify authorization of private broadcast channels through the HTTP endpoint. */
class SecurityBroadcastChannelAuthorizationFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** A guest cannot authenticate to a private city channel. */
    public function test_guest_cannot_authenticate_to_private_channel(): void
    {
        $city = City::factory()->create();

        $this->postJson('/broadcasting/auth', $this->channelRequest('private-services.city.'.$city->id))
            ->assertForbidden();
    }

    /** An authenticated user can authenticate to their own private user channel. */
    public function test_user_can_authenticate_to_own_private_channel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', $this->channelRequest('private-App.User.'.$user->id))
            ->assertOk();
    }

    /** An authenticated user cannot authenticate to another user's private channel. */
    public function test_user_cannot_authenticate_to_another_users_private_channel(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', $this->channelRequest('private-App.User.'.$otherUser->id))
            ->assertForbidden();
    }

    /** A user with read access to a city can authenticate to its private channel. */
    public function test_user_can_authenticate_to_visible_city_channel(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', $this->channelRequest('private-services.city.'.$city->id))
            ->assertOk();
    }

    /** A user cannot authenticate to a private city channel outside their visible cities. */
    public function test_user_cannot_authenticate_to_foreign_city_channel(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create();

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', $this->channelRequest('private-services.city.'.$city->id))
            ->assertForbidden();
    }

    /** A user cannot authenticate to an unregistered private channel. */
    public function test_user_cannot_authenticate_to_unregistered_private_channel(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/broadcasting/auth', $this->channelRequest('private-unregistered.channel'))
            ->assertForbidden();
    }

    /** @return array{socket_id: string, channel_name: string} */
    private function channelRequest(string $channelName): array
    {
        return [
            'socket_id' => '123.456',
            'channel_name' => $channelName,
        ];
    }
}
