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

namespace Tests\Unit\Listeners;

use App\Events\AbsenceUpdated;
use App\Listeners\SendAbsenceWorkflowNotification;
use App\Mail\Absence\AbsenceRequested;
use App\Models\Leave\Absence;
use App\Models\People\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AbsenceListenerUnitTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_absence_workflow_notification_can_be_instantiated(): void
    {
        /** @var class-string $listenerClass Erwartete Listener-Klasse für die Laufzeitprüfung. */
        $listenerClass = SendAbsenceWorkflowNotification::class;
        $listener = new SendAbsenceWorkflowNotification;
        $this->assertInstanceOf($listenerClass, $listener);
    }

    public function test_handle_does_nothing_when_no_workflow_defined(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'test@example.com']);
        $absence = Absence::factory()->create(['user_id' => $user->id]);
        // No vacationAdmins or vacationApprovers → workflow not active

        $event = new AbsenceUpdated($absence);
        $listener = new SendAbsenceWorkflowNotification;
        $listener->handle($event);

        Mail::assertNothingSent();
    }

    public function test_handle_sends_mail_for_new_absence_with_workflow(): void
    {
        Mail::fake();

        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $admin = User::factory()->create(['email' => 'admin@example.com']);
        $absence = Absence::factory()->create([
            'user_id' => $owner->id,
            'workflow_status' => Absence::STATUS_NEW,
        ]);
        // Assign an admin so the workflow is active (pivot needs relation column)
        $owner->vacationAdmins()->attach($admin->id, ['relation' => 'vacation_admin']);

        $event = new AbsenceUpdated($absence);
        $listener = new SendAbsenceWorkflowNotification;
        $listener->handle($event);

        Mail::assertQueued(AbsenceRequested::class);
    }
}
