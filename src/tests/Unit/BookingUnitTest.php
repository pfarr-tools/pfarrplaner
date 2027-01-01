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

namespace Tests\Unit;

use App\Actions\Booking\CreateBooking;
use App\Actions\Booking\DeleteBooking;
use App\Actions\Booking\UpdateBooking;
use App\Architecture\ModuleRegistry;
use App\Events\Models\Booking\CreatedBooking;
use App\Events\Models\Booking\DeletedBooking;
use App\Events\Models\Booking\UpdatedBooking;
use App\Http\Controllers\AbstractCRUDController;
use App\Http\Controllers\Api\AbstractApiCRUDController;
use App\Models\People\User;
use App\Models\Seating\Booking;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class BookingUnitTest extends TestCase
{
    private User $user;

    public function test_booking_can_be_created_via_factory(): void
    {
        $booking = Booking::factory()->create();
        $this->assertCount(1, Booking::all());
    }

    public function test_booking_extends_eloquent_model(): void
    {
        $parents = class_parents(Booking::class);
        $this->assertIsArray($parents);
        $this->assertContains(Model::class, $parents);
    }

    public function test_booking_controller_classes_exist(): void
    {
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Booking::class)->webController, AbstractCRUDController::class));
        $this->assertTrue(is_subclass_of((string) app(ModuleRegistry::class)->definitionFor(Booking::class)->apiController, AbstractApiCRUDController::class));
    }

    public function test_booking_contracts_resolve(): void
    {
        $this->assertInstanceOf(CreateBooking::class, app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'create')));
        $this->assertInstanceOf(UpdateBooking::class, app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'update')));
        $this->assertInstanceOf(DeleteBooking::class, app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'delete')));
    }

    public function test_booking_can_be_created_via_action(): void
    {
        Event::fake();

        $service = Service::factory()->create();
        /** @var CreateBooking $createAction */
        $createAction = app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'create'));
        $booking = $createAction->create($this->user, [
            'service_id' => $service->id,
            'name' => 'Mustermann',
            'first_name' => 'Max',
            'contact' => 'max@example.com',
            'number' => 1,
            'fixed_seat' => '',
            'override_seats' => '',
            'override_split' => '',
            'email' => 'max@example.com',
        ]);

        $this->assertSame($service->id, $booking->service_id);
        Event::assertDispatched(CreatedBooking::class);
    }

    public function test_booking_can_be_updated_via_action(): void
    {
        Event::fake();

        $booking = Booking::factory()->create();
        /** @var UpdateBooking $updateAction */
        $updateAction = app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'update'));
        $updated = $updateAction->update($this->user, $booking, [
            'name' => 'Musterfrau',
            'first_name' => 'Anna',
            'contact' => 'anna@example.com',
            'number' => 2,
            'fixed_seat' => '',
            'override_seats' => '',
            'override_split' => '',
            'email' => 'anna@example.com',
        ]);

        $this->assertSame('Musterfrau', $updated->name);
        Event::assertDispatched(UpdatedBooking::class);
    }

    public function test_booking_can_be_deleted_via_action(): void
    {
        Event::fake();

        $booking = Booking::factory()->create();
        /** @var DeleteBooking $deleteAction */
        $deleteAction = app(app(ModuleRegistry::class)->requireContractFor(Booking::class, 'delete'));
        $result = $deleteAction->delete($this->user, $booking);

        $this->assertTrue($result);
        $this->assertCount(0, Booking::all());
        Event::assertDispatched(DeletedBooking::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }
}
