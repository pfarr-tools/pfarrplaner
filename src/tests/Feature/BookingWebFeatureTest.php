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

use App\Models\Location;
use App\Models\People\User;
use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BookingWebFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    public function test_editor_loads(): void
    {
        $booking = Booking::factory()->create();
        $this->actingAs($this->user)
            ->get(route('booking.edit', $booking->id))
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('Service/Registrations/BookingEditor'));
    }

    public function test_store_creates_booking(): void
    {
        $service = Service::factory()->create();

        $this->actingAs($this->user)
            ->post(route('booking.store'), [
                'service_id' => $service->id,
                'name' => 'Mustermann',
                'first_name' => 'Max',
                'contact' => 'max@example.com',
                'number' => 1,
                'fixed_seat' => '',
                'override_seats' => '',
                'override_split' => '',
                'email' => 'max@example.com',
            ])
            ->assertRedirect(route('service.edit', ['service' => $service->slug, 'tab' => 'registrations']));

        $this->assertDatabaseCount('bookings', 1);
    }

    /**
     * Prüft, dass eine Anmeldung mit festem Platz nach der Serialisierung weiterhin gespeichert wird.
     */
    public function test_store_creates_booking_with_fixed_seat(): void
    {
        $service = $this->createRowBasedService(4);

        $this->actingAs($this->user)
            ->post(route('booking.store'), [
                'service_id' => $service->id,
                'name' => 'Mustermann',
                'first_name' => 'Max',
                'contact' => 'max@example.com',
                'number' => 1,
                'fixed_seat' => '01',
                'override_seats' => '',
                'override_split' => '',
                'email' => 'max@example.com',
            ])
            ->assertRedirect(route('service.edit', ['service' => $service->slug, 'tab' => 'registrations']));

        $this->assertDatabaseCount('bookings', 1);
        $this->assertDatabaseHas('bookings', [
            'service_id' => $service->id,
            'fixed_seat' => '01',
        ]);
    }

    /**
     * Prüft, dass ein bereits vergebener fester Platz nicht erneut angenommen wird.
     */
    public function test_store_rejects_second_booking_for_same_fixed_seat(): void
    {
        $service = $this->createRowBasedService(4);
        $data = [
            'service_id' => $service->id,
            'name' => 'Mustermann',
            'first_name' => 'Max',
            'contact' => 'max@example.com',
            'number' => 1,
            'fixed_seat' => '01',
            'override_seats' => '',
            'override_split' => '',
            'email' => 'max@example.com',
        ];

        $this->actingAs($this->user)->post(route('booking.store'), $data)
            ->assertRedirect(route('service.edit', ['service' => $service->slug, 'tab' => 'registrations']));
        $this->actingAs($this->user)->post(route('booking.store'), $data)
            ->assertSessionHasErrors(['number', 'fixed_seat'], null, 'createBooking');

        $this->assertDatabaseCount('bookings', 1);
    }

    /**
     * Legt einen Gottesdienst mit einer einzelnen, ungeteilten Sitzreihe an.
     *
     * @param  int  $seats  Anzahl der Plätze in der Reihe.
     * @return Service Gottesdienst mit reihenbasierter Sitzplatzvergabe.
     */
    private function createRowBasedService(int $seats): Service
    {
        $location = Location::factory()->create();
        $section = SeatingSection::factory()->create([
            'location_id' => $location->id,
            'priority' => 1,
        ]);
        SeatingRow::factory()->create([
            'seating_section_id' => $section->id,
            'title' => '01',
            'seats' => $seats,
            'divides_into' => 1,
            'split' => '',
        ]);

        return Service::factory()->create([
            'location_id' => $location->id,
            'registration_max' => $seats,
        ]);
    }
}
