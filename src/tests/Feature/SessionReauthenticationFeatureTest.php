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
use App\Services\SecurityReauthenticationService;
use App\Services\SessionRegistryService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Inertia\Testing\AssertableInertia as Assert;
use RoundlyConsulting\TwoFactor\Contracts\TwoFactorService;
use Tests\TestCase;

/**
 * Prüft die erneute Bestätigung vor sicherheitsrelevanten Kontoänderungen.
 */
final class SessionReauthenticationFeatureTest extends TestCase
{
    /** Ohne frische Authentifizierung bleibt die E-Mail-Adresse unverändert. */
    public function test_email_change_requires_recent_authentication(): void
    {
        $user = User::factory()->create();
        $stale = now()->subHours(2)->getTimestamp();

        $this->actingAs($user)
            ->withSession($this->staleSession($user, $stale))
            ->patchJson(route('user.profile.save'), [
                'last_name' => $user->last_name,
                'email' => 'changed@example.test',
            ])
            ->assertStatus(423);

        $freshUser = $user->fresh();
        self::assertNotNull($freshUser);
        self::assertSame($user->email, $freshUser->email);
    }

    /** Unveränderte E-Mail-Adressen benötigen keine zusätzliche Bestätigung. */
    public function test_profile_save_without_email_change_needs_no_confirmation(): void
    {
        $user = User::factory()->create();
        $stale = now()->subHours(2)->getTimestamp();

        $this->actingAs($user)
            ->withSession($this->staleSession($user, $stale))
            ->patch(route('user.profile.save'), [
                'last_name' => 'Neuer Name',
                'email' => $user->email,
            ])
            ->assertRedirect(route('home'));

        $freshUser = $user->fresh();
        self::assertNotNull($freshUser);
        self::assertSame('Neuer Name', $freshUser->last_name);
    }

    /** Eine frische Anmeldung erlaubt die Änderung der E-Mail-Adresse. */
    public function test_fresh_authentication_allows_email_change(): void
    {
        $user = User::factory()->create();
        $now = now()->getTimestamp();

        $this->actingAs($user)
            ->withSession([
                SessionRegistryService::STARTED_AT_KEY => $now,
                SecurityReauthenticationService::MARKER_KEY => [
                    'user_id' => $user->getKey(),
                    'at' => $now,
                    'method' => 'login',
                ],
            ])
            ->patch(route('user.profile.save'), [
                'last_name' => $user->last_name,
                'email' => 'fresh@example.test',
            ])
            ->assertRedirect(route('home'));

        $freshUser = $user->fresh();
        self::assertNotNull($freshUser);
        self::assertSame('fresh@example.test', $freshUser->email);
    }

    /** Der vorhandene TOTP-Weg bestätigt die Identität ohne neue Passwortlogik. */
    public function test_totp_code_confirms_identity_and_unlocks_sensitive_changes(): void
    {
        $user = User::factory()->create();
        $setup = $user->startTwoFactorEnrolment();
        $user->confirmTwoFactor(app(TwoFactorService::class)->currentCode($setup->secret));
        $this->travel(61)->seconds();
        $userId = $user->getKey();
        self::assertIsScalar($userId);
        RateLimiter::clear('security-reauth:'.(string) $userId);
        $stale = now()->subHours(2)->getTimestamp();

        $this->actingAs($user)
            ->withSession($this->staleSession($user, $stale))
            ->get(route('security.confirm'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/ConfirmSecurity')
                ->where('twoFactorEnabled', true));

        $this->actingAs($user)
            ->post(route('security.confirm.store'), [
                'code' => app(TwoFactorService::class)->currentCode($setup->secret),
            ])
            ->assertRedirect(route('user.profile', ['tab' => 'security']));

        /** @var array<string, mixed>|null $marker */
        $marker = Session::get(SecurityReauthenticationService::MARKER_KEY);
        self::assertIsArray($marker);
        self::assertSame('totp', $marker['method'] ?? null);

        $this->actingAs($user)
            ->patch(route('user.profile.save'), [
                'last_name' => $user->last_name,
                'email' => 'confirmed@example.test',
            ])
            ->assertRedirect(route('home'));

        $freshUser = $user->fresh();
        self::assertNotNull($freshUser);
        self::assertSame('confirmed@example.test', $freshUser->email);
    }

    /** Vertretene Sitzungen dürfen keine Faktoren oder Kontodaten ändern. */
    public function test_impersonated_session_cannot_confirm_security_changes(): void
    {
        $user = User::factory()->create();
        $now = now()->getTimestamp();

        $this->actingAs($user)
            ->withSession([
                ...$this->freshSession($user, $now),
                'adminUserSwitchBack' => 999,
            ])
            ->postJson(route('user.two-factor.start'), [])
            ->assertForbidden();

        $this->actingAs($user)
            ->withSession([
                ...$this->freshSession($user, $now),
                'adminUserSwitchBack' => 999,
            ])
            ->patchJson(route('user.profile.save'), [
                'last_name' => $user->last_name,
                'email' => 'proxy@example.test',
            ])
            ->assertForbidden();
    }

    /**
     * Erzeugt eine Sitzung mit abgelaufener Bestätigung.
     *
     * @param  User  $user  Angemeldetes Benutzerkonto.
     * @param  int  $timestamp  Zeitpunkt der ursprünglichen Anmeldung.
     * @return array<string, mixed> Sitzungswerte für withSession().
     */
    private function staleSession(User $user, int $timestamp): array
    {
        return [
            SessionRegistryService::STARTED_AT_KEY => $timestamp,
            SecurityReauthenticationService::MARKER_KEY => [
                'user_id' => $user->getKey(),
                'at' => $timestamp,
                'method' => 'login',
            ],
        ];
    }

    /**
     * Erzeugt eine frisch authentifizierte Sitzung.
     *
     * @param  User  $user  Angemeldetes Benutzerkonto.
     * @param  int  $timestamp  Zeitpunkt der Anmeldung.
     * @return array<string, mixed> Sitzungswerte für withSession().
     */
    private function freshSession(User $user, int $timestamp): array
    {
        return [
            SessionRegistryService::STARTED_AT_KEY => $timestamp,
            SecurityReauthenticationService::MARKER_KEY => [
                'user_id' => $user->getKey(),
                'at' => $timestamp,
                'method' => 'login',
            ],
        ];
    }
}
