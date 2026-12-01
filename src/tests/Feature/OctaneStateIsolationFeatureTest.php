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

use App\Exceptions\Handler;
use App\Models\People\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Laravel\Octane\Events\RequestReceived;
use Laravel\Octane\Listeners\FlushAuthenticationState;
use Laravel\Octane\Listeners\FlushQueuedCookies;
use Laravel\Octane\Listeners\FlushSessionState;
use Laravel\Octane\Listeners\GiveNewRequestInstanceToApplication;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use ReflectionObject;
use Tests\TestCase;

/**
 * Prüft den State-Reset zwischen Requests im selben Application-Objekt.
 */
class OctaneStateIsolationFeatureTest extends TestCase
{
    /**
     * Listener, die Benutzer-, Session- und Request-Zustand zurücksetzen.
     *
     * Die konkreten Klassen bleiben als Literale erhalten, damit die
     * Instanziierung im Test statisch auf die vorhandenen `handle()`-Methoden
     * geprüft werden kann.
     */
    private const STATE_LISTENERS = [
        FlushSessionState::class,
        FlushAuthenticationState::class,
        FlushQueuedCookies::class,
        GiveNewRequestInstanceToApplication::class,
    ];

    /**
     * Der Request-Binding wird mit jedem neuen Request ausgetauscht.
     */
    public function test_request_binding_is_replaced_for_each_request(): void
    {
        $firstRequest = Request::create('/erster');
        $secondRequest = Request::create('/zweiter');

        $listener = new GiveNewRequestInstanceToApplication;
        $listener->handle(new RequestReceived($this->app, $this->app, $firstRequest));
        $this->assertSame($firstRequest, $this->app->make('request'));

        $listener->handle(new RequestReceived($this->app, $this->app, $secondRequest));
        $this->assertSame($secondRequest, $this->app->make('request'));
    }

    /**
     * Aufeinanderfolgende Requests im selben Prozess sehen keinen fremden Request-Pfad mehr.
     */
    public function test_request_state_does_not_leak_between_operations(): void
    {
        $listener = new GiveNewRequestInstanceToApplication;

        foreach (['/kalender', '/admin'] as $uri) {
            $request = Request::create($uri);
            $listener->handle(new RequestReceived($this->app, $this->app, $request));

            $this->assertSame($uri, $this->app->make('request')->getRequestUri());
        }
    }

    /**
     * Die Konfiguration enthält alle Listener für Benutzer-, Session- und Cookie-Reset.
     */
    public function test_state_listeners_for_user_state_are_configured(): void
    {
        $configured = $this->configuredStateListeners();

        foreach (self::STATE_LISTENERS as $listener) {
            $this->assertContains($listener, $configured);
        }
    }

    /**
     * Benutzer-, Session- und Cookie-Zustand wird vor dem nächsten Request verworfen.
     */
    public function test_user_state_is_cleared_before_the_next_request_in_the_same_application(): void
    {
        $user = User::factory()->create();
        $firstRequest = Request::create('/erster');
        $secondRequest = Request::create('/zweiter');

        $this->beginOctaneRequest($firstRequest);
        $this->app->make('auth')->guard()->setUser($user);
        $this->app->make('session')->put('tenant_marker', 'benutzer-a');
        $this->app->make('cookie')->queue('tenant_marker', 'benutzer-a');

        $this->assertSame($user->getAuthIdentifier(), $this->app->make('auth')->guard()->id());

        $this->beginOctaneRequest($secondRequest);

        $this->assertNull($this->app->make('auth')->guard()->user());
        $this->assertNull($this->app->make('session')->get('tenant_marker'));
        $this->assertSame([], $this->app->make('cookie')->getQueuedCookies());
        $this->assertSame($secondRequest, $this->app->make('request'));
    }

    /**
     * Anwendungs-Singletons speichern keinen Benutzer- oder Request-Zustand.
     */
    public function test_application_singletons_hold_no_user_or_request_state(): void
    {
        $user = User::factory()->create();
        $this->app->make('auth')->guard()->setUser($user);

        /** @var list<class-string> $singletons */
        $singletons = [Handler::class, PasskeyLoginResponseContract::class];

        foreach ($singletons as $abstract) {
            $singleton = $this->app->make($abstract);
            $this->assertTrue(is_object($singleton));

            foreach ((new ReflectionObject($singleton))->getProperties() as $property) {
                if (! $property->isInitialized($singleton)) {
                    continue;
                }
                $value = $property->getValue($singleton);
                $this->assertFalse($value instanceof Authenticatable);
                $this->assertFalse($value instanceof Request);
            }
        }
    }

    /**
     * Führt die konfigurierten Reset-Listener für einen simulierten Worker-Request aus.
     *
     * @param  Request  $request  Eingehender Request des simulierten Zyklus.
     */
    private function beginOctaneRequest(Request $request): void
    {
        $configured = $this->configuredStateListeners();
        $event = new RequestReceived($this->app, $this->app, $request);

        foreach (self::STATE_LISTENERS as $listenerClass) {
            if (! in_array($listenerClass, $configured, true)) {
                continue;
            }
            (new $listenerClass)->handle($event);
        }
    }

    /**
     * Liest die für RequestReceived konfigurierten State-Reset-Listener aus.
     *
     * Die zur Laufzeit eingelesene Konfiguration ist zunächst `mixed`. Die
     * Form wird geprüft, bevor die Liste der Listener-Klassen gelesen wird;
     * ungültige Einträge werden verworfen.
     *
     * @return list<class-string> Konfigurierte Listener-Klassen.
     */
    private function configuredStateListeners(): array
    {
        $config = require base_path('config/octane.php');
        if (! is_array($config) || ! array_key_exists('listeners', $config)) {
            return [];
        }

        $listeners = $config['listeners'];
        if (! is_array($listeners) || ! array_key_exists(RequestReceived::class, $listeners)) {
            return [];
        }

        $configured = $listeners[RequestReceived::class];
        if (! is_array($configured)) {
            return [];
        }

        /** @var list<class-string> $stateListeners */
        $stateListeners = [];
        foreach ($configured as $listenerClass) {
            if (is_string($listenerClass) && class_exists($listenerClass)) {
                $stateListeners[] = $listenerClass;
            }
        }

        return $stateListeners;
    }
}
