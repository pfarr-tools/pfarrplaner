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

use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\Auth\OAuthClientService;
use App\GraphQL\Auth\OAuthError;
use App\Models\OAuthAccessToken;
use App\Models\OAuthClient;
use App\Models\Organization;
use App\Models\Places\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\Support\GraphqlApiTestHelpers;
use Tests\TestCase;

/**
 * Prüft Tokenverwaltung, OAuth-Clientverwaltung und organisatorische Administrationsgrenzen.
 */
final class GraphqlIntegrationsManagementFeatureTest extends TestCase
{
    use GraphqlApiTestHelpers;
    use RefreshDatabase;

    public function test_personal_tokens_can_be_limited_to_read_scopes_and_legacy_wildcard_is_rejected_for_graphql(): void
    {
        $user = $this->graphqlUser();

        $this->actingAs($user)->post(route('tokens.create'), [
            'title' => 'Skript',
            'scopes' => ['calendars:read', 'documents:read'],
        ])->assertOk();
        $scoped = PersonalAccessToken::query()->where('tokenable_id', $user->id)->latest('id')->firstOrFail();
        self::assertSame(['calendars:read', 'documents:read'], $scoped->abilities);

        $this->actingAs($user)->from(route('tokens.index'))
            ->post(route('tokens.create'), ['title' => 'Leer'])
            ->assertSessionHasErrors('scopes');
        self::assertSame(1, PersonalAccessToken::query()->where('tokenable_id', $user->id)->count());

        $this->actingAs($user)->post(route('tokens.create'), [
            'title' => 'Allgemein',
            'token_type' => 'general',
        ])->assertOk();
        $general = PersonalAccessToken::query()
            ->where('tokenable_id', $user->id)
            ->where('name', 'Allgemein')
            ->firstOrFail();
        self::assertSame(['*'], $general->abilities);

        $legacyWildcard = $user->createToken('Legacy-Wildcard')->plainTextToken;
        $this->graphqlRequest($legacyWildcard, '{ viewer { subjectType } }')->assertStatus(401);

        $new = $user->createToken('Scoped', [GraphqlScope::CALENDARS_READ->value]);
        $this->graphqlRequest($new->plainTextToken, '{ viewer { subjectType } }')->assertOk();

        $this->actingAs($user)->from(route('tokens.index'))->post(route('tokens.create'), [
            'title' => 'Ungültig',
            'scopes' => ['calendars:write'],
        ])->assertSessionHasErrors('scopes.0');

        $this->actingAs($user)->delete(route('tokens.destroy', ['token' => $scoped->id]))
            ->assertRedirect(route('tokens.index'));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $scoped->id]);
    }

    public function test_users_manage_only_their_own_oauth_clients_and_see_secret_once(): void
    {
        $user = $this->graphqlUser();
        $other = $this->graphqlUser();
        $this->actingAs($user)->post(route('oauth.clients.store'), [
            'name' => 'Mein Client',
            'client_type' => 'confidential',
            'redirect_uris' => "https://client.example/cb\nhttps://client.example/cb2",
            'scopes' => ['calendars:read'],
        ])->assertRedirect(route('oauth.clients.index'))
            ->assertSessionHas('oauth_client_secret');
        $client = OAuthClient::query()->where('name', 'Mein Client')->firstOrFail();
        $secret = session('oauth_client_secret');
        self::assertIsString($secret);
        self::assertNotSame($secret, $client->secret_hash);
        self::assertSame(hash('sha256', $secret), $client->secret_hash);
        self::assertSame($user->id, $client->created_by_user_id);

        $this->actingAs($user)->get(route('oauth.clients.index'))->assertOk();

        $this->actingAs($other)->post(route('oauth.clients.rotate-secret', ['oauthClient' => $client]))->assertForbidden();
        $this->actingAs($other)->delete(route('oauth.clients.destroy', ['oauthClient' => $client]))->assertForbidden();
        self::assertTrue($client->refresh()->isUsable());

        $this->actingAs($user)->post(route('oauth.clients.rotate-secret', ['oauthClient' => $client]))
            ->assertRedirect(route('oauth.clients.index'))
            ->assertSessionHas('oauth_client_secret');
        $newSecret = session('oauth_client_secret');
        self::assertIsString($newSecret);
        self::assertNotSame($secret, $newSecret);
        $service = app(OAuthClientService::class);
        try {
            $service->authenticateClient($client->client_id, $secret);
            self::fail('Altes Secret wurde akzeptiert.');
        } catch (OAuthError $error) {
            self::assertSame('invalid_client', $error->error);
        }
        self::assertSame($client->id, $service->authenticateClient($client->client_id, $newSecret)->id);

        $grant = OAuthAccessToken::query()->create([
            'token_hash' => hash('sha256', 'test-grant-token'),
            'oauth_client_id' => $client->id,
            'user_id' => $user->id,
            'scopes' => ['calendars:read'],
            'expires_at' => now()->addMinutes(15),
        ]);
        $this->actingAs($other)->delete(route('oauth.clients.revoke-grant', ['accessToken' => $grant]))->assertForbidden();
        $this->actingAs($user)->delete(route('oauth.clients.revoke-grant', ['accessToken' => $grant]))
            ->assertRedirect(route('oauth.clients.index'));
        self::assertNotNull($grant->refresh()->revoked_at);

        $this->actingAs($user)->delete(route('oauth.clients.destroy', ['oauthClient' => $client]))
            ->assertRedirect(route('oauth.clients.index'));
        self::assertFalse($client->refresh()->isUsable());
    }

    public function test_organization_clients_require_active_org_admin_rights(): void
    {
        $city = City::factory()->createOne();
        $admin = $this->graphqlUser([$city->id]);
        $admin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $secondAdmin = $this->graphqlUser([$city->id]);
        $secondAdmin->cities()->syncWithoutDetaching([$city->id => ['permission' => 'a']]);
        $member = $this->graphqlUser([$city->id]);
        $orgRoleAdmin = $this->graphqlUser();
        $organization = Organization::query()->create([
            'uuid' => (string) Str::uuid(),
            'type' => 'parish',
            'name' => 'Organisation',
            'legacy_city_id' => $city->id,
        ]);
        DB::table('organization_user')->insert([
            'organization_id' => $organization->id,
            'user_id' => $orgRoleAdmin->id,
            'role' => 'admin',
            'valid_from' => now('Europe/Berlin')->toDateString(),
            'valid_to' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($member)->post(route('oauth.clients.store'), [
            'name' => 'Verboten',
            'client_type' => 'confidential',
            'redirect_uris' => '',
            'scopes' => ['calendars:read'],
            'organization_id' => $organization->id,
        ])->assertSessionHasErrors('client');
        self::assertSame(0, OAuthClient::query()->where('name', 'Verboten')->count());

        $this->actingAs($admin)->post(route('oauth.clients.store'), [
            'name' => 'Org-Integration',
            'client_type' => 'confidential',
            'redirect_uris' => '',
            'scopes' => ['calendars:read'],
            'organization_id' => $organization->id,
        ])->assertRedirect(route('oauth.clients.index'))
            ->assertSessionHas('oauth_client_secret');
        $client = OAuthClient::query()->where('name', 'Org-Integration')->firstOrFail();
        self::assertSame($organization->id, $client->organization_id);
        self::assertSame(['client_credentials'], $client->grant_types);

        $this->actingAs($member)->post(route('oauth.clients.rotate-secret', ['oauthClient' => $client]))->assertForbidden();
        $this->actingAs($secondAdmin)->post(route('oauth.clients.rotate-secret', ['oauthClient' => $client]))
            ->assertRedirect(route('oauth.clients.index'));
        $this->actingAs($orgRoleAdmin)->post(route('oauth.clients.rotate-secret', ['oauthClient' => $client]))
            ->assertRedirect(route('oauth.clients.index'));

        $client->refresh()->forceFill([
            'active' => true,
            'revoked_at' => null,
        ])->save();
        $this->actingAs($admin)->delete(route('oauth.clients.destroy', ['oauthClient' => $client]))
            ->assertRedirect(route('oauth.clients.index'));
        self::assertFalse($client->refresh()->isUsable());
    }
}
