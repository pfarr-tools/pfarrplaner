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
use App\Models\Places\City;
use Illuminate\Http\Request;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Listeners\FlushAuthenticationState;
use Laravel\Octane\Listeners\FlushQueuedCookies;
use Laravel\Octane\Listeners\FlushSessionState;
use Laravel\Octane\Listeners\GiveNewRequestInstanceToApplication;
use Tests\TestCase;

/**
 * Prüft die Mandanten- und Benutzergrenze zwischen Requests im selben Worker.
 *
 * Das PHPUnit-Gegenstück zum echten Octane-Integrationstest simuliert den
 * State-Reset eines langlebigen Prozesses und prüft anschließend die
 * Gemeindesicht über die reale API-Route mit Sanctum-Tokens.
 */
final class OctaneUserIsolationFeatureTest extends TestCase
{
    /**
     * Relevante Reset-Listener aus der Octane-Konfiguration.
     *
     * @var list<class-string>
     */
    private const STATE_LISTENERS = [
        FlushSessionState::class,
        FlushAuthenticationState::class,
        FlushQueuedCookies::class,
        GiveNewRequestInstanceToApplication::class,
    ];

    /**
     * Zwei Benutzer mit verschiedenen Gemeinden sehen im selben Prozess nur eigene Daten.
     */
    public function test_consecutive_requests_do_not_leak_cities_between_users(): void
    {
        $cityA = City::factory()->create(['name' => 'Gemeinde Alpha']);
        $cityB = City::factory()->create(['name' => 'Gemeinde Beta']);
        $userA = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Alpha']);
        $userB = User::factory()->create(['first_name' => 'Berta', 'last_name' => 'Beta']);
        $userA->cities()->attach($cityA->id, ['permission' => 'r']);
        $userB->cities()->attach($cityB->id, ['permission' => 'r']);
        $tokenA = $userA->createToken('octane-isolation-a')->plainTextToken;
        $tokenB = $userB->createToken('octane-isolation-b')->plainTextToken;

        $this->beginOctaneRequest(Request::create('/api/kirchengemeinden'));
        $this->withToken($tokenA)->getJson('/api/kirchengemeinden')
            ->assertOk()
            ->assertJsonFragment(['id' => $cityA->id, 'name' => 'Gemeinde Alpha'])
            ->assertJsonMissing(['id' => $cityB->id]);

        $this->beginOctaneRequest(Request::create('/api/kirchengemeinden'));
        $this->assertNull($this->app->make('auth')->guard()->user());

        $this->withToken($tokenB)->getJson('/api/kirchengemeinden')
            ->assertOk()
            ->assertJsonFragment(['id' => $cityB->id, 'name' => 'Gemeinde Beta'])
            ->assertJsonMissing(['id' => $cityA->id]);
        $this->assertSame($userB->getAuthIdentifier(), $this->app->make('auth')->guard()->id());
    }

    /**
     * Viele abwechselnde Requests lassen keinen Fremdzustand zurück.
     */
    public function test_alternating_requests_keep_tenant_boundaries_intact(): void
    {
        $cityA = City::factory()->create(['name' => 'Gemeinde Alpha']);
        $cityB = City::factory()->create(['name' => 'Gemeinde Beta']);
        $userA = User::factory()->create(['first_name' => 'Anna', 'last_name' => 'Alpha']);
        $userB = User::factory()->create(['first_name' => 'Berta', 'last_name' => 'Beta']);
        $userA->cities()->attach($cityA->id, ['permission' => 'r']);
        $userB->cities()->attach($cityB->id, ['permission' => 'r']);
        $tokenA = $userA->createToken('octane-isolation-a')->plainTextToken;
        $tokenB = $userB->createToken('octane-isolation-b')->plainTextToken;

        for ($round = 0; $round < 6; $round++) {
            $useFirstUser = $round % 2 === 0;
            $token = $useFirstUser ? $tokenA : $tokenB;
            $ownCity = $useFirstUser ? $cityA : $cityB;
            $foreignCity = $useFirstUser ? $cityB : $cityA;

            $this->beginOctaneRequest(Request::create('/api/kirchengemeinden'));
            $this->withToken($token)->getJson('/api/kirchengemeinden')
                ->assertOk()
                ->assertJsonFragment(['id' => $ownCity->id])
                ->assertJsonMissing(['id' => $foreignCity->id]);
        }
    }

    /**
     * Ein authentifizierter Vorgang darf danach keine offene Session hinterlassen.
     */
    public function test_unauthenticated_request_after_authenticated_request_is_rejected(): void
    {
        $city = City::factory()->create(['name' => 'Gemeinde Alpha']);
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $token = $user->createToken('octane-isolation')->plainTextToken;

        $this->beginOctaneRequest(Request::create('/api/kirchengemeinden'));
        $this->withToken($token)->getJson('/api/kirchengemeinden')->assertOk();

        $this->beginOctaneRequest(Request::create('/api/kirchengemeinden'));
        $this->flushHeaders()->getJson('/api/kirchengemeinden')->assertUnauthorized();
    }

    /**
     * Führt die konfigurierten Reset-Listener für einen simulierten Worker-Request aus.
     *
     * @param  Request  $request  Eingehender Request des simulierten Zyklus.
     */
    private function beginOctaneRequest(Request $request): void
    {
        /** @var array{listeners: array<class-string, list<class-string>>} $config */
        $config = require base_path('config/octane.php');
        $configured = $config['listeners'][RequestReceived::class] ?? [];
        $event = new RequestReceived($this->app, $this->app, $request);

        foreach ($configured as $listenerClass) {
            if (! in_array($listenerClass, self::STATE_LISTENERS, true)) {
                continue;
            }
            (new $listenerClass)->handle($event);
        }
    }
}
