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

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\People\User;
use Illuminate\Contracts\Session\Session as SessionContract;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class HandleInertiaRequestsFeatureTest extends TestCase
{
    /**
     * Resolve shared props directly from the middleware, bypassing HTTP stack.
     *
     * @return array<string, mixed> Shared Inertia properties.
     */
    protected function sharedProps(): array
    {
        $middleware = $this->app->make(HandleInertiaRequests::class);
        $request = request();
        /** @var SessionManager $sessionManager Session manager bound in the test container. */
        $sessionManager = $this->app->make('session');
        /** @var SessionContract $session Active session driver to attach to the request. */
        $session = $sessionManager->driver();
        $request->setLaravelSession($session);

        return $middleware->share($request);
    }

    /**
     * Shared props always include flash and errors keys, even for guest requests.
     */
    public function test_shared_props_contain_flash_and_errors(): void
    {
        $props = $this->sharedProps();

        $this->assertArrayHasKey('flash', $props);
        $this->assertArrayHasKey('errors', $props);
    }

    /**
     * The guest contract matches the central TypeScript definition.
     */
    public function test_guest_shared_props_keys_match_frontend_contract(): void
    {
        $expected = [
            'activeTab', 'appName', 'appProvider', 'bible', 'csrfToken', 'currentRoute',
            'demo', 'dev', 'errors', 'flash', 'helpPage', 'labels', 'manualBaseUrl',
            'package', 'pixabayEnabled', 'route', 'version',
        ];
        sort($expected);

        $actual = array_keys($this->sharedProps());
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    /**
     * The authenticated contract matches the central TypeScript definition.
     */
    public function test_authenticated_shared_props_keys_match_frontend_contract(): void
    {
        $this->actingAs(User::factory()->create());

        $expected = [
            'activeTab', 'adminUserSwitchBack', 'appName', 'appProvider', 'bible', 'csrfToken',
            'currentRoute', 'currentUser', 'demo', 'dev', 'errors', 'flash', 'helpPage',
            'interstitials', 'labels', 'manualBaseUrl', 'menu', 'package', 'pixabayEnabled',
            'route', 'sessionId', 'settings', 'version',
        ];
        sort($expected);

        $actual = array_keys($this->sharedProps());
        sort($actual);

        $this->assertSame($expected, $actual);
    }

    /**
     * Flash messages stored in the session appear in the shared flash prop.
     */
    public function test_flash_messages_are_shared(): void
    {
        Session::put('success', 'Gespeichert');
        Session::put('type', 'success');

        $props = $this->sharedProps();

        /** @var array<string, mixed> $flash Flash prop with one resolver per message. */
        $flash = value($props['flash']);
        $this->assertSame('Gespeichert', value($flash['success']));
        $this->assertSame('success', value($flash['type']));
    }

    /**
     * Validation errors stored in the session appear in the shared errors prop.
     */
    public function test_validation_errors_are_shared(): void
    {
        $errors = new MessageBag(['name' => ['Das Feld ist erforderlich.']]);
        Session::put('errors', new ViewErrorBag()->put('default', $errors));

        $props = $this->sharedProps();

        /** @var callable(): object $resolveErrors Resolver for the shared validation errors. */
        $resolveErrors = $props['errors'];
        $shared = $resolveErrors();
        $this->assertObjectHasProperty('name', $shared);
    }

    public function test_authenticated_shared_props_contain_interstitials(): void
    {
        config()->set('interstitials.items', [
            'breaking-change' => [
                'enabled' => true,
                'audience' => 'all',
                'title' => 'Wichtige Änderung',
            ],
        ]);

        $user = User::factory()->create();
        $this->actingAs($user);

        $props = $this->sharedProps();

        $this->assertArrayHasKey('interstitials', $props);
        $this->assertArrayHasKey('sessionId', $props);
        /** @var callable(): list<array{key: string}> $resolveInterstitials Resolver for active interstitials. */
        $resolveInterstitials = $props['interstitials'];
        /** @var callable(): string $resolveSessionId Resolver for the current session id. */
        $resolveSessionId = $props['sessionId'];
        $this->assertSame('breaking-change', $resolveInterstitials()[0]['key']);
        $this->assertIsString($resolveSessionId());
    }
}
