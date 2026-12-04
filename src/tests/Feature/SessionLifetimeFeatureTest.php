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
use App\Services\SessionRegistryService;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

/**
 * Prüft die absolute maximale Lebensdauer einer aktiven Sitzung.
 */
final class SessionLifetimeFeatureTest extends TestCase
{
    /** Eine zu lange aktive Sitzung wird unabhängig von der Aktivität beendet. */
    public function test_session_is_terminated_after_absolute_lifetime(): void
    {
        $user = User::factory()->create();
        config(['session.absolute_lifetime' => 1]);

        $this->actingAs($user)
            ->withSession([
                SessionRegistryService::STARTED_AT_KEY => now()->subMinutes(5)->getTimestamp(),
            ])
            ->get(route('home'))
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Die Sitzung war zu lange aktiv. Bitte melde dich erneut an.');

        self::assertFalse(Auth::guard('web')->check());
    }

    /** Innerhalb der absoluten Lebensdauer bleibt die Sitzung nutzbar. */
    public function test_session_within_absolute_lifetime_remains_usable(): void
    {
        $user = User::factory()->create();
        config(['session.absolute_lifetime' => 30]);

        $this->actingAs($user)
            ->withSession([
                SessionRegistryService::STARTED_AT_KEY => now()->subMinutes(2)->getTimestamp(),
            ])
            ->get(route('home'))
            ->assertOk();

        self::assertTrue(Auth::guard('web')->check());
    }

    /** Eine Sitzung ohne Beginnmarkierung erhält sie bei der ersten Anfrage. */
    public function test_started_at_is_recorded_on_first_authenticated_request(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))->assertOk();

        self::assertIsNumeric(session(SessionRegistryService::STARTED_AT_KEY));
    }
}
