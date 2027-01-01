<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\UserLeaveService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Abwesenheits- und Verfügbarkeitslogik eines Benutzers.
 */
class UserLeaveServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Vertretungen, Poolverantwortung und Abwesenheitsprüfungen.
     */
    public function test_replacements_poolmasters_absences_and_city_duty_are_preserved(): void
    {
        $this->travelTo(Carbon::parse('2026-06-15 10:00:00'));
        $user = User::factory()->create(['manage_absences' => true]);
        $owner = User::factory()->create();
        $ownerAbsence = Absence::factory()->create([
            'user_id' => $owner->id,
            'from' => '2026-06-10',
            'to' => '2026-06-20',
        ]);
        Absence::factory()->create([
            'user_id' => $user->id,
            'from' => '2026-06-10',
            'to' => '2026-06-20',
        ]);
        $replacement = Replacement::factory()->create([
            'absence_id' => $ownerAbsence->id,
            'from' => '2026-06-10',
            'to' => '2026-06-20',
        ]);
        $replacement->users()->attach($user->id);
        $city = City::factory()->create();
        $pool = Pool::factory()->create();
        $pool->cities()->attach($city->id);
        Poolmaster::factory()->create([
            'pool_id' => $pool->id,
            'user_id' => $user->id,
            'start' => '2026-06-01',
            'end' => '2026-06-30',
        ]);
        $service = Service::factory()->create(['date' => Carbon::parse('2026-06-15 10:00:00')]);
        $service->participants()->attach($user->id, ['category' => 'P']);

        $leave = app(UserLeaveService::class);
        self::assertSame([$replacement->id], $leave->currentReplacements($user)->pluck('id')->all());
        self::assertSame(1, $leave->currentlyMasteredPools($user)->count());
        self::assertNotNull($leave->isAbsent($user, '2026-06-15', true));
        self::assertNull($leave->isAbsent($user, '2026-06-15'));
        self::assertFalse($leave->isAbsent($user, '2026-06-25'));
        $busyServices = $leave->isBusy($user, '2026-06-15', true);
        self::assertIsObject($busyServices);
        self::assertSame([$service->id], $busyServices->pluck('id')->all());
        self::assertTrue($leave->isCurrentlyPoolmasterForCity($user, $city));
        self::assertTrue($leave->viewableAbsenceUsers($user)->contains('id', $user->id));
        self::assertSame($leave->currentReplacements($user)->pluck('id')->all(), $user->currentReplacements()->pluck('id')->all());
        self::assertTrue($user->isCurrentlyPoolmasterForCity($city));
    }

    /**
     * Prüft die Freigabeliste für Abwesenheiten.
     */
    public function test_approvable_users_and_pending_absences_are_resolved(): void
    {
        $approver = User::factory()->create(['manage_absences' => true]);
        $employee = User::factory()->create();
        $employee->approvers()->attach($approver->id);
        $absence = Absence::factory()->create([
            'user_id' => $employee->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);
        $leave = app(UserLeaveService::class);

        self::assertTrue($leave->approvableUsers($approver)->contains('id', $employee->id));
        self::assertTrue($leave->absencesToBeApproved($approver)->contains('id', $absence->id));
        $delegated = $approver->absencesToBeApproved();
        self::assertInstanceOf(Collection::class, $delegated);
        self::assertTrue($delegated->contains('id', $absence->id));
    }
}
