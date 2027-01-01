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

use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Seating\Booking;
use App\Models\Seating\SeatingRow;
use App\Models\Seating\SeatingSection;
use App\Models\Service;
use App\Seating\MaximumBasedSeatFinder;
use App\Seating\RowBasedSeatFinder;
use App\Services\ServiceSeatingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Sitzplatz- und Kapazitätslogik.
 */
class ServiceSeatingServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft kapazitätsbasiertes Sitzmodell, Buchungen und Delegation.
     */
    public function test_capacity_based_seating_and_delegation_work(): void
    {
        $city = City::factory()->create();
        $location = Location::factory()->create(['city_id' => $city->id]);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'registration_max' => 10,
        ]);
        $participant = User::factory()->create();
        $service->participants()->attach($participant->id, ['category' => 'P']);
        Booking::factory()->create(['service_id' => $service->id, 'number' => 2]);
        $service->refresh();
        $seating = app(ServiceSeatingService::class);

        self::assertInstanceOf(MaximumBasedSeatFinder::class, $seating->seatFinder($service));
        self::assertSame(10, $seating->maximumCapacity($service));
        self::assertSame(8, $seating->remainingCapacity($service));
        self::assertFalse($seating->hasSeats($service));
        self::assertSame('8 / 10', $seating->freeSeatsText($service));
        self::assertSame(3, $seating->estimatePeoplePresent($service));
        self::assertSame($seating->remainingCapacity($service), $service->remainingCapacity);
        self::assertSame($seating->maximumCapacity($service), $service->maximumCapacity);
        self::assertSame($seating->seatingTable($service), $service->seating);
    }

    /**
     * Prüft reihenbasiertes Sitzmodell bei vorhandenen Sitzbereichen.
     */
    public function test_row_based_seating_is_selected_for_locations_with_sections(): void
    {
        $city = City::factory()->create();
        $location = Location::factory()->create(['city_id' => $city->id]);
        $section = SeatingSection::factory()->create(['location_id' => $location->id]);
        SeatingRow::factory()->create(['seating_section_id' => $section->id, 'seats' => 20]);
        $service = Service::factory()->create(['city_id' => $city->id, 'location_id' => $location->id]);
        $service->load('location.seatingSections');

        $seating = app(ServiceSeatingService::class);
        self::assertInstanceOf(RowBasedSeatFinder::class, $seating->seatFinder($service));
        self::assertTrue($seating->hasSeats($service));
        self::assertSame(20, $seating->maximumCapacity($service));
        self::assertInstanceOf(RowBasedSeatFinder::class, $service->getSeatFinder());
    }
}
