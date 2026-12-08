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

namespace Tests\Unit\Services;

use App\Models\Leave\Absence;
use App\Models\People\User;
use App\Models\Service;
use App\Services\FuneralAvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Prüft die kalendertaggenaue Berechnung der Beerdigungsverfügbarkeit.
 */
class FuneralAvailabilityServiceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Die zwei Wochen nach einer Abwesenheit enthalten zwölf auswählbare Tage.
     */
    public function test_it_returns_the_fourteen_calendar_days_after_absence_without_sundays(): void
    {
        $service = new FuneralAvailabilityService;

        $dates = $service->selectableDatesAfter(CarbonImmutable::parse('2026-12-02', 'Europe/Berlin'));

        $this->assertSame([
            '2026-12-03', '2026-12-04', '2026-12-05',
            '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12',
            '2026-12-14', '2026-12-15', '2026-12-16',
        ], $dates);
    }

    /**
     * Gespeicherte Zeitfenster werden aus der Abwesenheitsbeziehung geladen.
     */
    public function test_it_persists_manual_availability_for_an_absence(): void
    {
        $absence = Absence::factory()->create([
            'from' => '2026-12-01 00:00:00',
            'to' => '2026-12-02 22:59:59',
        ]);
        $service = new FuneralAvailabilityService;

        $service->synchronizeForAbsence($absence, [
            ['date' => '2026-12-03', 'morning' => false, 'local_standard' => true, 'afternoon' => true],
        ]);

        $this->assertDatabaseHas('funeral_availabilities', [
            'absence_id' => $absence->id,
            'date' => '2026-12-03',
            'morning_available' => false,
            'local_standard_available' => true,
            'afternoon_available' => true,
        ]);
        $this->assertCount(12, $service->configurationForAbsence($absence));
    }

    /**
     * Automatische Konflikte werden getrennt von manuellen Werten bereitgestellt.
     */
    public function test_it_reports_other_absences_and_services_as_automatic_restrictions(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create([
            'user_id' => $user->id,
            'from' => '2026-12-01 00:00:00',
            'to' => '2026-12-02 22:59:59',
        ]);
        Absence::factory()->create([
            'user_id' => $user->id,
            'from' => '2026-12-02 23:00:00',
            'to' => '2026-12-03 22:59:59',
            'reason' => 'Vertraulicher Grund',
        ]);
        $service = Service::factory()->create([
            'date' => CarbonImmutable::parse('2026-12-04 10:00', 'Europe/Berlin')->setTimezone('UTC'),
        ]);
        $service->pastors()->attach($user->id, ['category' => 'P']);

        $restrictions = (new FuneralAvailabilityService)->automaticRestrictionsForAbsence($absence);

        $this->assertSame(['absence'], $restrictions['2026-12-03']);
        $this->assertSame(['existing_service'], $restrictions['2026-12-04']);
    }

    /**
     * Manuelle Teilverfügbarkeit bleibt von automatisch berechneten Konflikten getrennt.
     */
    public function test_it_returns_manual_time_windows_for_a_person_and_date(): void
    {
        $user = User::factory()->create();
        $absence = Absence::factory()->create([
            'user_id' => $user->id,
            'from' => '2026-12-01 00:00:00',
            'to' => '2026-12-02 22:59:59',
        ]);
        $availability = new FuneralAvailabilityService;
        $availability->synchronizeForAbsence($absence, [[
            'date' => '2026-12-03', 'morning' => true, 'local_standard' => true, 'afternoon' => false,
        ]]);

        $result = $availability->availabilityForUsers(new Collection([$user]), '2026-12-03');

        $this->assertSame('limited', $result[0]['status']);
        $this->assertSame(['manual_unavailability'], $result[0]['reasons']);
        $this->assertSame(['morning' => true, 'local_standard' => true, 'afternoon' => false], $result[0]['time_windows']);
    }

    /**
     * Gottesdienste sperren den ganzen Tag; der aktuelle Gottesdienst kann ausgenommen werden.
     */
    public function test_it_marks_existing_services_unavailable_and_supports_excluding_the_edited_service(): void
    {
        $user = User::factory()->create();
        $service = Service::factory()->create([
            'date' => CarbonImmutable::parse('2026-12-03 10:00', 'Europe/Berlin')->setTimezone('UTC'),
        ]);
        $service->pastors()->attach($user->id, ['category' => 'P']);
        $availability = new FuneralAvailabilityService;

        $restricted = $availability->availabilityForUsers(new Collection([$user]), '2026-12-03');
        $excludingEditedService = $availability->availabilityForUsers(
            new Collection([$user]),
            '2026-12-03',
            (int) $service->id,
        );

        $this->assertFalse($restricted[0]['available']);
        $this->assertSame(['existing_service'], $restricted[0]['reasons']);
        $this->assertTrue($excludingEditedService[0]['available']);
        $this->assertSame([], $excludingEditedService[0]['reasons']);
    }
}
