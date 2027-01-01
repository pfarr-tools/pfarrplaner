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

namespace Tests\Unit\Policies;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Places\City;
use App\Policies\AbsencePolicy;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class AbsencePolicyUnitTest extends TestCase
{
    use RefreshDatabase;

    private AbsencePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new AbsencePolicy;
        // Create permissions so hasPermissionTo() does not throw
        Permission::findOrCreate('fremden-urlaub-bearbeiten', 'web');
    }

    public function test_owner_can_view_own_absence(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $user->id]);
        $this->assertTrue($this->policy->view($user, $absence));
    }

    public function test_owner_can_update_own_absence(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $user->id]);
        $this->assertTrue($this->policy->update($user, $absence));
    }

    public function test_owner_can_delete_own_absence(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $user->id]);
        $this->assertTrue($this->policy->delete($user, $absence));
    }

    public function test_stranger_cannot_update_others_absence(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $owner->id]);
        $this->assertFalse($this->policy->update($stranger, $absence));
    }

    public function test_manager_with_flag_can_create_absence(): void
    {
        $user = User::factory()->create(['manage_absences' => true]);
        $this->assertTrue($this->policy->create($user));
    }

    public function test_regular_user_cannot_create_absence_for_others(): void
    {
        $user = User::factory()->create(['manage_absences' => false]);
        $this->assertFalse($this->policy->create($user));
    }

    public function test_self_administer_returns_true_when_no_admins_assigned(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $user->id]);
        $this->assertTrue($this->policy->selfAdminister($user, $absence));
    }

    public function test_self_administer_returns_false_for_others_absence(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $absence = Absence::factory()->create(['user_id' => $owner->id]);
        $this->assertFalse($this->policy->selfAdminister($other, $absence));
    }

    /** Die Berechtigung für fremde Abwesenheiten gilt nur in passenden Gemeinden. */
    public function test_foreign_leave_permission_requires_matching_city(): void
    {
        $city = City::factory()->create();
        $otherCity = City::factory()->create();
        $owner = User::factory()->create();
        $owner->homeCities()->attach($city->id);
        $absence = Absence::factory()->create(['user_id' => $owner->id]);
        $manager = User::factory()->create();
        $manager->givePermissionTo('fremden-urlaub-bearbeiten');
        $manager->cities()->attach($city->id, ['permission' => 'w']);
        $foreignManager = User::factory()->create();
        $foreignManager->givePermissionTo('fremden-urlaub-bearbeiten');
        $foreignManager->cities()->attach($otherCity->id, ['permission' => 'w']);

        $this->assertTrue($this->policy->update($manager, $absence));
        $this->assertFalse($this->policy->update($foreignManager, $absence));
    }

    /** Die historische Pfarrer-Ausnahme sperrt die Fremdbearbeitung, außer als zugewiesene Urlaubsadministration. */
    public function test_pastor_exception_and_vacation_admin_override(): void
    {
        $city = City::factory()->create();
        $pastor = User::factory()->create();
        $pastor->assignRole(RoleService::ROLE_PASTOR);
        $pastor->homeCities()->attach($city->id);
        $absence = Absence::factory()->create(['user_id' => $pastor->id]);
        $manager = User::factory()->create();
        $manager->givePermissionTo('fremden-urlaub-bearbeiten');
        $manager->cities()->attach($city->id, ['permission' => 'w']);

        $this->assertFalse($this->policy->update($manager, $absence));

        $pastor->vacationAdmins()->attach($manager->id, ['relation' => 'vacation_admin']);
        $freshAbsence = $absence->fresh();
        $this->assertNotNull($freshAbsence);
        $this->assertTrue($this->policy->update($manager, $freshAbsence));
    }

    /** Urlaubsadministrationen dürfen ohne Gemeinderecht bearbeiten; genehmigende Personen erst im laufenden Workflow. */
    public function test_vacation_admin_and_workflow_status_control_access(): void
    {
        $owner = User::factory()->create();
        $manager = User::factory()->create();
        $approver = User::factory()->create();
        $owner->vacationAdmins()->attach($manager->id, ['relation' => 'vacation_admin']);
        $owner->vacationApprovers()->attach($approver->id, ['relation' => 'vacation_approver']);
        $absence = Absence::factory()->create([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);

        $this->assertTrue($this->policy->update($manager, $absence));
        $this->assertFalse($this->policy->update($approver, $absence));

        $absence->update(['workflow_status' => Absence::STATUS_CHECKED]);
        $this->assertTrue($this->policy->update($approver, $absence));
    }
}
