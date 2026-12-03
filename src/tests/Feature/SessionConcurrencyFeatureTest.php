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
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Prüft die Begrenzung gleichzeitiger Sitzungen und die Widerrufskette.
 */
final class SessionConcurrencyFeatureTest extends TestCase
{
    /** Ältere Sitzungen werden beim Initialisieren auf die erlaubte Anzahl gekürzt. */
    public function test_concurrent_sessions_are_limited_to_configured_maximum(): void
    {
        config(['session.driver' => 'database', 'session.max_concurrent_sessions' => 2]);
        $user = User::factory()->create();
        foreach (range(0, 3) as $index) {
            DB::table('sessions')->insert([
                'id' => 'concurrent-session-'.$index,
                'user_id' => $user->getKey(),
                'payload' => serialize([]),
                'last_activity' => now()->subMinutes($index)->getTimestamp(),
            ]);
        }

        $request = $this->requestWithDatabaseSession();
        app(SessionRegistryService::class)->initialize($request, $user);

        self::assertSame(1, DB::table('sessions')->where('user_id', $user->getKey())->count());
        self::assertDatabaseHas('sessions', ['id' => 'concurrent-session-0']);
        self::assertIsNumeric($request->session()->get(SessionRegistryService::STARTED_AT_KEY));
    }

    /** Die Registry listet Sitzungen ohne vertrauliche Rohdaten und widerruft sie gezielt. */
    public function test_registry_lists_and_terminates_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        $request = $this->requestWithDatabaseSession();
        $currentId = $request->session()->getId();
        $now = now()->getTimestamp();

        DB::table('sessions')->insert([
            [
                'id' => $currentId,
                'user_id' => $user->getKey(),
                'payload' => serialize([
                    SessionRegistryService::STARTED_AT_KEY => $now - 120,
                    SessionRegistryService::LABEL_KEY => 'Chrome auf Windows',
                ]),
                'last_activity' => $now,
            ],
            [
                'id' => 'foreign-session-01',
                'user_id' => $user->getKey(),
                'payload' => serialize([
                    SessionRegistryService::STARTED_AT_KEY => $now - 600,
                    SessionRegistryService::LABEL_KEY => 'Safari auf Apple-Gerät',
                ]),
                'last_activity' => $now - 300,
            ],
        ]);
        $request->setUserResolver(static fn () => $user);

        /** @var SessionRegistryService $registry */
        $registry = app(SessionRegistryService::class);
        $sessions = $registry->list($user, $request);

        self::assertCount(2, $sessions);
        self::assertTrue($sessions[0]['current']);
        self::assertSame('Chrome auf Windows', $sessions[0]['label']);
        self::assertSame('foreign-session-01', $sessions[1]['id']);
        self::assertFalse($registry->terminate($user, $currentId, $request));
        self::assertTrue($registry->terminate($user, 'foreign-session-01', $request));
        self::assertDatabaseMissing('sessions', ['id' => 'foreign-session-01']);

        // Der Sammelwiderruf entfernt nur die übrigen fremden Sitzungen.
        DB::table('sessions')->insert([
            'id' => 'foreign-session-02',
            'user_id' => $user->getKey(),
            'payload' => serialize([
                SessionRegistryService::STARTED_AT_KEY => $now - 300,
                SessionRegistryService::LABEL_KEY => 'Firefox auf Linux',
            ]),
            'last_activity' => $now - 60,
        ]);
        self::assertSame(1, $registry->terminateAll($user, $request, true));
        self::assertDatabaseMissing('sessions', ['id' => 'foreign-session-02']);
        self::assertDatabaseHas('sessions', ['id' => $currentId]);
    }

    /** Ohne Datenbanksitzungen bietet die Registry keine Widerrufsmöglichkeit an. */
    public function test_registry_is_unavailable_without_database_sessions(): void
    {
        config(['session.driver' => 'file']);

        self::assertFalse(app(SessionRegistryService::class)->isSupported());
    }

    /**
     * Baut eine Anfrage mit einem gestarteten Datenbanksitzungsspeicher auf.
     *
     * @return Request Anfrage mit Sitzung.
     */
    private function requestWithDatabaseSession(): Request
    {
        $request = Request::create('/test');
        /** @var SessionManager $manager */
        $manager = $this->app->make('session');
        $session = $manager->driver('database');
        self::assertInstanceOf(Session::class, $session);
        $request->setLaravelSession($session);
        $session->start();

        return $request;
    }
}
