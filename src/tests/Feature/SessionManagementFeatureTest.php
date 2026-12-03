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
use App\Services\RoleService;
use App\Services\SessionRegistryService;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Prüft die Sitzungsverwaltung für Benutzer:innen und Super-Administratoren.
 */
final class SessionManagementFeatureTest extends TestCase
{
    /** Die eigene Ansicht zeigt Sitzungen, aber keine vertraulichen Rohdaten. */
    public function test_user_can_see_own_sessions_without_raw_client_data(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $this->addSession($user, 'foreign-session-01', 'Chrome auf Windows', now()->subMinutes(5)->getTimestamp());
        $this->addSession($user, 'foreign-session-02', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) SehrGeheim', now()->subMinutes(6)->getTimestamp());

        $response = $this->actingAs($user)->get(route('user.sessions.index'));

        $response->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Sessions')
                ->where('supported', true)
                ->where('sessions.1.id', 'foreign-session-01')
                ->where('sessions.1.label', 'Chrome auf Windows')
                ->where('sessions.2.id', 'foreign-session-02')
                ->where('sessions.2.label', 'Sitzung'));
        self::assertStringNotContainsString('Mozilla/5.0', (string) $response->getContent());
        self::assertStringNotContainsString('SehrGeheim', (string) $response->getContent());
    }

    /** Benutzer:innen können fremde Sitzungen des eigenen Kontos einzeln beenden. */
    public function test_user_can_terminate_one_foreign_session(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $this->addSession($user, 'foreign-session-01', 'Safari auf Apple-Gerät');

        $this->actingAs($user)
            ->post(route('user.sessions.destroy', 'foreign-session-01'))
            ->assertRedirect(route('user.sessions.index'));

        self::assertDatabaseMissing('sessions', ['id' => 'foreign-session-01']);
    }

    /**
     * Der Sammelwiderruf lässt die aktuelle Sitzung bestehen.
     *
     * Der Test-Client startet für die POST-Anfrage eine eigene Sitzung; die
     * Kennung der zu schützenden Sitzung wird daher nach dem Request aus dem
     * tatsächlich verwendeten Session-Store gelesen.
     */
    public function test_user_can_terminate_all_foreign_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $this->addSession($user, 'foreign-session-01', 'Chrome auf Windows');
        $this->addSession($user, 'foreign-session-02', 'Firefox auf Linux');

        $this->actingAs($user)
            ->post(route('user.sessions.destroy-all'))
            ->assertRedirect(route('user.sessions.index'));

        $currentId = $this->app['session']->getId();
        self::assertSame(0, DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->where('id', '!=', $currentId)
            ->count());
        self::assertDatabaseHas('sessions', ['id' => $currentId, 'user_id' => $user->getKey()]);
    }

    /** Super-Administratoren dürfen Sitzungen anderer Kontome ansehen und beenden. */
    public function test_super_admin_can_manage_sessions_of_another_account(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $target = User::factory()->create();
        $this->addSession($target, 'foreign-session-01', 'Chrome auf Windows');

        $this->actingAs($admin)
            ->get(route('admin.user.sessions.index', $target))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/User/Sessions')
                ->where('user.id', $target->getKey())
                ->where('sessions.0.id', 'foreign-session-01'));

        $this->actingAs($admin)
            ->post(route('admin.user.sessions.destroy', [$target, 'foreign-session-01']))
            ->assertRedirect(route('admin.user.sessions.index', $target));

        self::assertDatabaseMissing('sessions', ['id' => 'foreign-session-01']);
    }

    /** Ein Administrator ohne Super-Admin-Rolle erhält keinen Zugriff auf fremde Sitzungen. */
    public function test_regular_admin_cannot_manage_foreign_sessions(): void
    {
        config(['session.driver' => 'database']);
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_ADMIN);
        $target = User::factory()->create();

        $this->actingAs($admin)
            ->get(route('admin.user.sessions.index', $target))
            ->assertForbidden();
        $this->actingAs($admin)
            ->post(route('admin.user.sessions.destroy', [$target, 'foreign-session-01']))
            ->assertForbidden();
    }

    /** Ohne Datenbanksitzungen bleibt die Ansicht erreichbar, bietet aber keinen Widerruf an. */
    public function test_session_page_reports_unsupported_driver(): void
    {
        config(['session.driver' => 'file']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('user.sessions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profile/Sessions')
                ->where('supported', false)
                ->where('sessions.0.current', true));
    }

    /**
     * Legt eine exemplarische Sitzung für das Zielkonto an.
     *
     * @param  User  $user  Konto der Sitzung.
     * @param  string  $id  Sitzungskennung.
     * @param  string  $label  Nicht identifizierende Gerätebezeichnung.
     * @param  int|null  $lastActivity  Zeitpunkt der letzten Aktivität.
     */
    private function addSession(
        User $user,
        string $id,
        string $label = 'Chrome auf Windows',
        ?int $lastActivity = null,
    ): void {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->getKey(),
            'payload' => serialize([
                SessionRegistryService::STARTED_AT_KEY => now()->subHour()->getTimestamp(),
                SessionRegistryService::LABEL_KEY => $label,
            ]),
            'last_activity' => $lastActivity ?? now()->getTimestamp(),
        ]);
    }
}
