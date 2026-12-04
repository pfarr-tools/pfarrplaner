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

use App\Listeners\LogLogout;
use App\Listeners\LogSuccessfulLogin;
use App\Models\People\User;
use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Route;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Mockery\VerificationDirector;
use Tests\TestCase;

/** Prüft die sicherheitsrelevante Protokollierung von Anmeldung und Kontrollablehnungen. */
final class SecurityLoggingFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Erzeugt eine Anfrage mit einer benannten Route ohne HTTP-Dispatch.
     *
     * @param  string  $uri  Angefragter Pfad
     * @param  string  $name  Routenname für die Verfahrenszuordnung
     * @return Request Anfrage mit Route-Resolver
     */
    private function requestWithRoute(string $uri, string $name): Request
    {
        $request = Request::create($uri, 'POST');
        $route = new Route('POST', $uri, static fn () => null);
        $route->name($name);
        $request->setRouteResolver(static fn () => $route);

        return $request;
    }

    /** Erfolgreiche E-Mail-Link-Anmeldung wird ohne Adresse oder Token protokolliert. */
    public function test_successful_email_link_login_is_logged_without_personal_data(): void
    {
        $log = Log::spy();
        $user = User::factory()->create(['email' => 'geheim@example.test']);
        $token = str_repeat('a', 64);
        $linkId = DB::table('passwordless_login_links')->insertGetId([
            'user_id' => $user->getKey(),
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->withSession(['login.link.confirmation_id' => $linkId])
            ->post(route('login.link.confirm'))
            ->assertRedirect();

        $this->assertAuthenticatedAs($user);
        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context) use ($token): bool {
            $serialized = serialize($context);

            return $level === 'info'
                && $message === SecurityEventLogger::EVENT_LOGIN_SUCCESS
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_SUCCESS
                && ($context['mechanism'] ?? null) === SecurityEventLogger::MECHANISM_EMAIL_LINK
                && isset($context['actor_ref'])
                && ! str_contains($serialized, 'geheim@example.test')
                && ! str_contains($serialized, $token)
                && ! str_contains($serialized, hash('sha256', $token));
        });
    }

    /** Ein fehlgeschlagener Anmeldeversuch protokolliert keine Zugangsdaten. */
    public function test_failed_login_event_never_logs_credentials(): void
    {
        $log = Log::spy();
        $user = User::factory()->create(['email' => 'geheim@example.test']);
        $request = $this->requestWithRoute('/login', 'login');
        $this->app->instance('request', $request);

        Event::dispatch(new Failed('web', $user, [
            'email' => 'geheim@example.test',
            'password' => 'SECRET-PASSWORT',
        ]));

        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context): bool {
            $serialized = serialize($context);

            return $level === 'warning'
                && $message === SecurityEventLogger::EVENT_LOGIN_FAILURE
                && ($context['reason'] ?? null) === SecurityEventLogger::REASON_INVALID_CREDENTIALS
                && is_string($context['actor_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['actor_ref']) === 1
                && ! str_contains($serialized, 'geheim@example.test')
                && ! str_contains($serialized, 'SECRET-PASSWORT');
        });
    }

    /**
     * Der Anmelde-Listener arbeitet mit einem Argument und protokolliert nur Verweise.
     *
     * Laravel ruft Event-Listener ausschließlich mit dem Ereignis auf. Der Test
     * ruft `handle()` deshalb bewusst ohne Request auf und prüft, dass Verfahren,
     * Quelle und Akteur weiterhin pseudonym im Log landen.
     */
    public function test_successful_login_listener_logs_only_pseudonymous_references(): void
    {
        $log = Log::spy();
        $user = User::factory()->create(['email' => 'geheim@example.test']);
        $request = $this->requestWithRoute('/passkey/login', 'passkey.login');
        $request->server->set('REMOTE_ADDR', '203.0.113.42');
        $this->app->instance('request', $request);

        app(LogSuccessfulLogin::class)->handle(new Login('web', $user, false));

        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context): bool {
            $serialized = serialize($context);

            return $level === 'info'
                && $message === SecurityEventLogger::EVENT_LOGIN_SUCCESS
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_SUCCESS
                && ($context['mechanism'] ?? null) === SecurityEventLogger::MECHANISM_PASSKEY
                && ($context['route'] ?? null) === 'passkey.login'
                && is_string($context['actor_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['actor_ref']) === 1
                && is_string($context['source_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['source_ref']) === 1
                && ! str_contains($serialized, 'geheim@example.test')
                && ! str_contains($serialized, '203.0.113.42');
        });
    }

    /**
     * Der Abmelde-Listener arbeitet mit einem Argument und protokolliert nur Verweise.
     *
     * Das Ereignis wird ohne Request übergeben; Route und Quelle müssen dennoch
     * aus der Anfrage im Container abgeleitet und personenbezogene Daten
     * ausgeschlossen werden.
     */
    public function test_logout_listener_logs_only_pseudonymous_references(): void
    {
        $log = Log::spy();
        $user = User::factory()->create(['email' => 'geheim@example.test']);
        $request = $this->requestWithRoute('/logout', 'logout');
        $request->server->set('REMOTE_ADDR', '203.0.113.42');
        $this->app->instance('request', $request);

        app(LogLogout::class)->handle(new Logout('web', $user));

        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context): bool {
            $serialized = serialize($context);

            return $level === 'info'
                && $message === SecurityEventLogger::EVENT_LOGOUT
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_SUCCESS
                && ($context['mechanism'] ?? null) === SecurityEventLogger::MECHANISM_SESSION
                && ($context['route'] ?? null) === 'logout'
                && is_string($context['actor_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['actor_ref']) === 1
                && is_string($context['source_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['source_ref']) === 1
                && ! str_contains($serialized, 'geheim@example.test')
                && ! str_contains($serialized, '203.0.113.42');
        });
    }

    /** Rate-Limit und abgelehnte Anmeldelinks werden als Kontrollereignisse erfasst. */
    public function test_rate_limit_and_link_rejection_are_logged(): void
    {
        $log = Log::spy();

        Event::dispatch(new RequestHandled(
            $this->requestWithRoute('/login/link', 'login.link.request'),
            new Response('', 429),
        ));
        Event::dispatch(new RequestHandled(
            $this->requestWithRoute('/login/link/confirm', 'login.link.confirm'),
            new Response('', 422),
        ));

        /** @var VerificationDirector $rateLimitVerification */
        $rateLimitVerification = $log->shouldHaveReceived('log');
        $rateLimitVerification->withArgs(static function (string $level, string $message, array $context): bool {
            return $level === 'warning'
                && $message === SecurityEventLogger::EVENT_CONTROL_RATE_LIMIT
                && ($context['reason'] ?? null) === SecurityEventLogger::REASON_RATE_LIMITED
                && ($context['status'] ?? null) === 429;
        });

        /** @var VerificationDirector $linkVerification */
        $linkVerification = $log->shouldHaveReceived('log');
        $linkVerification->withArgs(static function (string $level, string $message, array $context): bool {
            return $level === 'warning'
                && $message === SecurityEventLogger::EVENT_CONTROL_BUSINESS_LOGIC
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_BLOCKED
                && ($context['reason'] ?? null) === SecurityEventLogger::REASON_LINK_REJECTED
                && ($context['mechanism'] ?? null) === SecurityEventLogger::MECHANISM_EMAIL_LINK;
        });
    }

    /**
     * Administrative Wiederherstellung wird ohne Sicherheitscode protokolliert.
     *
     * Die Route ist hier benannt, aber nicht gebunden; die Protokollierung darf
     * deshalb nicht an einer LogicException scheitern.
     */
    public function test_admin_recovery_is_logged_without_the_totp_code(): void
    {
        $log = Log::spy();
        $request = $this->requestWithRoute('/benutzer/1/two-factor/recover', 'user.two-factor.recover');
        /** @var Store $session */
        $session = app('session')->driver();
        $session->put('type', 'success');
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        Event::dispatch(new RequestHandled($request, new Response('', 302)));

        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context): bool {
            $serialized = serialize($context);

            return $level === 'info'
                && $message === SecurityEventLogger::EVENT_ADMIN_RECOVERY
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_SUCCESS
                && ($context['mechanism'] ?? null) === SecurityEventLogger::MECHANISM_ADMIN_LINK
                && ($context['target_ref'] ?? null) === null
                && ! str_contains($serialized, '123456');
        });
    }

    /**
     * Ein gebundenes Zielkonto wird nur als pseudonymer Zielverweis protokolliert.
     *
     * Der Test sichert ab, dass das Entfernen des Request-Parameters aus dem
     * Listener die Zielpseudonymisierung nicht verliert.
     */
    public function test_admin_recovery_logs_bound_target_only_as_reference(): void
    {
        $log = Log::spy();
        $target = User::factory()->create(['email' => 'ziel@example.test']);
        $targetId = $target->getKey();
        self::assertIsScalar($targetId);
        $request = $this->requestWithRoute(
            '/benutzer/'.(string) $targetId.'/two-factor/recover',
            'user.two-factor.recover',
        );
        /** @var Route $route */
        $route = $request->route();
        $route->bind($request);
        $route->setParameter('user', $target);
        /** @var Store $session */
        $session = app('session')->driver();
        $session->put('type', 'success');
        $request->setLaravelSession($session);
        $this->app->instance('request', $request);

        Event::dispatch(new RequestHandled($request, new Response('', 302)));

        /** @var VerificationDirector $verification */
        $verification = $log->shouldHaveReceived('log');
        $verification->withArgs(static function (string $level, string $message, array $context): bool {
            $serialized = serialize($context);

            return $level === 'info'
                && $message === SecurityEventLogger::EVENT_ADMIN_RECOVERY
                && ($context['outcome'] ?? null) === SecurityEventLogger::OUTCOME_SUCCESS
                && is_string($context['target_ref'] ?? null)
                && preg_match('/^[a-f0-9]{16}$/', $context['target_ref']) === 1
                && ! str_contains($serialized, 'ziel@example.test');
        });
    }
}
