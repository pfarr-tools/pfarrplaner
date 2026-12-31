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

use App\CalDAV\Services\CalDavObjectService;
use App\Models\Calendar\External\CalendarConnection;
use App\Models\Leave\Absence;
use App\Models\People\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sichert die Urlaubssynchronisierung einer externen Kalenderverbindung ab.
 */
class CalendarConnectionVacationSyncFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Ohne Aktivierung werden keine Abwesenheiten synchronisiert.
     */
    public function test_vacations_are_not_synced_when_disabled(): void
    {
        $user = User::factory()->create();
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->id,
            'title' => 'Testkalender',
            'include_vacations' => false,
        ]);
        Absence::factory()->create([
            'user_id' => $user->id,
            'from' => now()->addDays(2)->toDateString(),
            'to' => now()->addDays(4)->toDateString(),
        ]);

        $objects = app(CalDavObjectService::class)->objectsFor($user, $connection->fresh() ?? $connection);

        $this->assertCount(0, $objects);
    }

    /**
     * Bei Aktivierung werden die Abwesenheiten des Benutzers zurückgegeben.
     */
    public function test_vacations_are_synced_when_boolean_flag_is_enabled(): void
    {
        $user = User::factory()->create();
        $connection = CalendarConnection::factory()->create([
            'user_id' => $user->id,
            'title' => 'Testkalender',
            'include_vacations' => true,
        ]);
        $absence = Absence::factory()->create([
            'user_id' => $user->id,
            'from' => now()->addDays(2)->toDateString(),
            'to' => now()->addDays(4)->toDateString(),
        ]);

        $objects = app(CalDavObjectService::class)->objectsFor($user, $connection->fresh() ?? $connection);

        $this->assertCount(1, $objects);
        $this->assertSame('App-Models-Leave-Absence--'.$absence->id.'.ics', $objects[0]->uri);
        $this->assertStringContainsString('UID:App-Models-Leave-Absence--'.$absence->id.'@', $objects[0]->calendarData);
    }
}
