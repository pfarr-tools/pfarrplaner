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

use App\Calendar\Services\RecurrenceExceptionService;
use App\Models\Announcements;
use App\Models\Calendar\Occurence;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Funeral;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Prüft Embed- und Berichtspfade auf der gemeinsamen Kalenderabfrage.
 */
final class CalendarEmbedMigrationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range(2024, 2029) as $year) {
            Storage::put("liturgy/{$year}.json", '{"Tage":[]}');
        }
        Storage::put('liturgy/.json', '{"Tage":[]}');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-01 12:00:00', 'Europe/Berlin'));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_public_embeds_render_recurring_occurrences_and_exclude_hidden_services(): void
    {
        $city = City::factory()->createOne(['name' => 'Embedstadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $series = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=3',
            'title' => 'SerienGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        app(RecurrenceExceptionService::class)->overrideOccurrence(
            $series,
            CarbonImmutable::parse('2026-06-14 10:00:00', 'Europe/Berlin')->utc(),
            ['title' => 'Geänderter SerienGD'],
        );
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-08 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'GeheimGD',
            'hidden' => true,
            'event_class' => 'service',
        ]);

        $this->get(route('embed.table-cities', [
            'ids' => (string) $city->id,
            'limit' => 10,
            'title' => 'Gottesdiensttabelle',
        ]))->assertOk()
            ->assertSee('Gottesdiensttabelle')
            ->assertSee('SerienGD')
            ->assertDontSee('GeheimGD');

        $events = $this->get(route('report.embed', [
            'report' => 'embedEventsTable',
            'cities' => [$city->id],
            'days' => 20,
        ]));
        $events->assertOk()
            ->assertSee('SerienGD')
            ->assertSee('Geänderter SerienGD')
            ->assertDontSee('GeheimGD');

        $signedEmbed = URL::signedRoute('embed.report', [
            'report' => 'WebBuilder',
            'cities' => [(string) $city->id],
            'eventClass' => 'service',
            'template' => 'neo.event-ul',
            'maxDays' => 20,
            'limit' => 10,
        ]);
        $webBuilder = $this->get($signedEmbed.'&cors-origin='.urlencode('https://embed.example.org'));
        $webBuilder->assertOk()
            ->assertSee('SerienGD')
            ->assertSee('Geänderter SerienGD')
            ->assertDontSee('GeheimGD');
    }

    public function test_baptismal_and_registration_embeds_only_expose_authorized_services(): void
    {
        $city = City::factory()->createOne();
        $location = Location::factory()->createOne(['city_id' => $city->id, 'name' => 'Taufkirche']);
        $visible = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'TaufGD',
            'baptism' => true,
            'needs_reservations' => true,
            'hidden' => false,
            'event_class' => 'service',
        ]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-08 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'GeheimesTaufGD',
            'baptism' => true,
            'needs_reservations' => true,
            'hidden' => true,
            'event_class' => 'service',
        ]);

        $this->get(route('embed.table-baptismalservices', [
            'ids' => (string) $city->id,
            'limit' => 5,
        ]))->assertOk()
            ->assertSee('Taufkirche')
            ->assertDontSee('GeheimesTaufGD');

        $this->get(route('report.embed', [
            'report' => 'embedRegistration',
            'cities' => (string) $city->id,
            'singleService' => $visible->getKey(),
        ]))->assertOk()
            ->assertSee('TaufGD')
            ->assertDontSee('GeheimesTaufGD');
    }

    public function test_user_vacation_embed_requires_object_authorization_and_uses_central_absence_data(): void
    {
        $target = User::factory()->createOne([
            'first_name' => 'Anna',
            'last_name' => 'Abwesend',
        ]);
        $foreign = User::factory()->createOne();
        $replacementUser = User::factory()->createOne([
            'first_name' => 'Paul',
            'last_name' => 'Vertretung',
        ]);
        $absence = Absence::factory()->createOne([
            'user_id' => $target->id,
            'from' => '2026-06-02',
            'to' => '2026-06-04',
            'reason' => 'Urlaub',
        ]);
        $replacement = Replacement::factory()->createOne([
            'absence_id' => $absence->id,
            'from' => '2026-06-02',
            'to' => '2026-06-04',
        ]);
        $replacement->users()->attach($replacementUser->id);

        $this->actingAs($target)
            ->get(route('embed.user.vacations', ['user' => $target]))
            ->assertOk()
            ->assertSee('Vertretung')
            ->assertSee('02.06.2026');

        $this->actingAs($foreign)
            ->get(route('embed.user.vacations', ['user' => $target]))
            ->assertForbidden();
    }

    public function test_newsletter_and_announcements_render_authorized_recurring_events(): void
    {
        $city = City::factory()->createOne(['name' => 'Berichtsstadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $mainService = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'HauptGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-09 18:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
            'title' => 'AndereGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-10 18:00:00', 'Europe/Berlin')->utc(),
            'title' => 'GeheimGD',
            'hidden' => true,
            'event_class' => 'service',
        ]);

        $announcements = new Announcements($mainService, $city);
        $titles = [];
        foreach ($announcements->getEvents()->flatten() as $occurrence) {
            if (! $occurrence instanceof Occurence) {
                continue;
            }
            $event = $occurrence->event;
            if ($event instanceof Service) {
                $title = $event->getAttribute('title');
                $titles[] = is_scalar($title) ? (string) $title : '';
            }
        }
        self::assertSame(['AndereGD'], $titles);
        self::assertStringNotContainsString('GeheimGD', $announcements->getEventsText());

        $user = User::factory()->createOne();
        $response = $this->actingAs($user)->post(route('reports.render', ['report' => 'newsletter']), [
            'cities' => [$city->id],
            'locations' => [$location->id],
            'start' => '2026-06-01',
            'end' => '2026-06-30',
            'includeWeeklyVerse' => false,
        ]);
        $response->assertOk()
            ->assertSee('AndereGD')
            ->assertDontSee('GeheimGD');
    }

    public function test_public_childrens_church_page_handles_only_old_services_without_range_error(): void
    {
        $city = City::factory()->createOne(['name' => 'Kinderstadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-05-01 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'Alter Kinderkirchentag',
            'cc' => true,
            'hidden' => false,
            'event_class' => 'service',
        ]);

        $this->get(route('cc-public', $city->name))
            ->assertOk()
            ->assertSee('Kinderkirche Kinderstadt');
    }

    public function test_billboard_report_renders_with_central_occurrences_and_absences(): void
    {
        $city = City::factory()->createOne([
            'name' => 'Meldestadt',
            'official_name' => 'Evangelische Kirchengemeinde Meldestadt',
        ]);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $actor = User::factory()->createOne();
        $actor->cities()->attach($city->id, ['permission' => 'w']);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;COUNT=2',
            'title' => 'MeldungsGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        Absence::factory()->createOne([
            'user_id' => $actor->id,
            'from' => '2026-06-08',
            'to' => '2026-06-09',
            'reason' => 'Urlaub',
        ]);

        $response = $this->actingAs($actor)->post(route('reports.render', ['report' => 'billBoard']), [
            'cities' => [$city->id],
            'start' => '2026-06-07',
            'printHeaders' => false,
            'pastors' => [$actor->id],
        ]);
        $response->assertOk();
    }

    public function test_report_services_do_not_query_occurrences_or_services_directly(): void
    {
        $files = array_map(
            static fn (string $path): string => ltrim(str_replace(base_path().'/', '', $path), '/'),
            glob(base_path('app/Reports/*Report.php')) ?: [],
        );
        $files = array_values(array_filter(
            $files,
            static fn (string $file): bool => ! str_contains($file, '/Abstract'),
        ));
        $files = array_merge($files, [
            'app/Http/Controllers/EmbedController.php',
            'app/Models/Announcements.php',
            'app/Http/Controllers/StreamingTroubleshooterController.php',
            'app/Http/Controllers/Extranet/ServiceController.php',
            'app/Mail/RegulatoryReportMail.php',
        ]);
        foreach ($files as $file) {
            $contents = file_get_contents(base_path($file));
            self::assertIsString($contents, $file);
            self::assertDoesNotMatchRegularExpression('/\b(?:Occurence|Service|Absence)::(?:query|where|find|findOrFail|with|select|inCities|between|startingFrom|endingAt|all)\b/', $contents, $file);
            self::assertDoesNotMatchRegularExpression('/\bnew\s+Occurence\b|\bOccurence::with\b|\bAbsence::with\b/', $contents, $file);
        }
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Reports/EmbedWebBuilderReport.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Reports/BillBoardReport.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Reports/FuneralsRelativesReport.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Models/Announcements.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Http/Controllers/StreamingTroubleshooterController.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Http/Controllers/Extranet/ServiceController.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Mail/RegulatoryReportMail.php')));
    }

    /**
     * Prüft den Angehörigenbericht auf der zentralen Kalenderschicht.
     */
    public function test_funerals_relatives_report_uses_central_service_data(): void
    {
        $city = City::factory()->createOne(['name' => 'Kasualienstadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $actor = User::factory()->createOne();
        $actor->cities()->attach($city->id, ['permission' => 'r']);
        $service = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'Trauergottesdienst',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        Funeral::factory()->createOne([
            'service_id' => $service->id,
            'announcement' => '07.06.2026',
        ]);

        $this->actingAs($actor)->post(route('reports.render', ['report' => 'funeralsRelatives']), [
            'city' => $city->id,
            'start' => '2026-06-01',
        ])->assertOk();
    }

    /**
     * Prüft die Extranet-Gottesdienstlisten auf der zentralen Kalenderschicht.
     */
    public function test_extranet_service_lists_use_central_query(): void
    {
        $city = City::factory()->createOne();
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $user = User::factory()->createOne();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $future = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'KünftigerGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        $future->participants()->attach($user->id, ['category' => 'P']);
        $future->touch();
        $past = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-05-10 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'VergangenerGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        $past->participants()->attach($user->id, ['category' => 'P']);
        $past->touch();

        $this->actingAs($user)
            ->getJson('/extranet/user/services/next')
            ->assertOk()
            ->assertJsonPath('services.0.id', $future->id);
        $this->actingAs($user)
            ->getJson('/extranet/user/services/past')
            ->assertOk()
            ->assertJsonPath('services.0.id', $past->id);
    }
}
