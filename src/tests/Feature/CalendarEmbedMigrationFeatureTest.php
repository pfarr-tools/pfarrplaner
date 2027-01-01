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
use App\Models\Ads\AdConfig;
use App\Models\Announcements;
use App\Models\Calendar\Occurence;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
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
        $files = [
            'app/Http/Controllers/EmbedController.php',
            'app/Reports/EmbedWebBuilderReport.php',
            'app/Reports/EmbedEventsTableReport.php',
            'app/Reports/EmbedStreamingReport.php',
            'app/Reports/EmbedRegistrationReport.php',
            'app/Reports/BillBoardReport.php',
            'app/Reports/AnnouncementsReport.php',
            'app/Reports/NewsletterReport.php',
            'app/Reports/OfferingPlanReport.php',
            'app/Reports/EventListReport.php',
            'app/Models/Announcements.php',
        ];
        foreach ($files as $file) {
            $contents = file_get_contents(base_path($file));
            self::assertIsString($contents, $file);
            self::assertDoesNotMatchRegularExpression('/\b(?:Occurence|Service|Absence)::(?:query|where|find|findOrFail|with|select|inCities|between|startingFrom|endingAt|all)\b/', $contents, $file);
            self::assertDoesNotMatchRegularExpression('/\bnew\s+Occurence\b|\bOccurence::with\b|\bAbsence::with\b/', $contents, $file);
        }
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Reports/EmbedWebBuilderReport.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Reports/BillBoardReport.php')));
        self::assertStringContainsString('CalendarEventQueryService', (string) file_get_contents(base_path('app/Models/Announcements.php')));
    }

    /**
     * Prüft, dass einmalige Nicht-Gottesdienst-Termine trotz Serienfilter erhalten bleiben.
     */
    public function test_announcements_exclude_regular_weekly_keeps_single_non_service_events(): void
    {
        $city = City::factory()->createOne();
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $main = Service::factory()->createOne([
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
            'date' => CarbonImmutable::parse('2026-06-08 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'EinmalEvent',
            'rrule' => '',
            'hidden' => false,
            'event_class' => 'event',
        ]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-09 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'WoechentlichEvent',
            'rrule' => 'FREQ=WEEKLY;INTERVAL=1;COUNT=2',
            'hidden' => false,
            'event_class' => 'event',
        ]);

        $announcements = new Announcements($main, $city, true);
        $titles = $announcements->getEvents()->flatten()->map(
            static function (mixed $occurrence): string {
                if (! $occurrence instanceof Occurence) {
                    return '';
                }
                $event = $occurrence->event;
                if (! $event instanceof Service) {
                    return '';
                }
                $title = $event->getAttribute('title');

                return is_scalar($title) ? (string) $title : '';
            },
        )->all();

        self::assertContains('EinmalEvent', $titles);
        self::assertNotContains('WoechentlichEvent', $titles);
    }

    /**
     * Prüft Datumsgrenzen und Offset 0 der Werbeplanung in Newsletter, Bekanntgaben und Embeds.
     */
    public function test_ad_schedule_uses_calendar_dates_for_newsletter_announcements_and_embeds(): void
    {
        $city = City::factory()->createOne(['name' => 'Werbestadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $actor = User::factory()->createOne();

        $newsletterSameDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'NewsletterHeute',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $newsletterSameDay->id,
            'slug' => 'newsletter',
            'offset' => 0,
            'ad_text' => 'Newsletter-Ad-Text',
        ]);
        $newsletterNextDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-08 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'NewsletterMorgen',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $newsletterNextDay->id,
            'slug' => 'newsletter',
            'offset' => 0,
            'ad_text' => 'Newsletter-Morgen-Ad-Text',
        ]);
        $newsletterResponse = $this->actingAs($actor)
            ->post(route('reports.render', ['report' => 'newsletter']), [
                'cities' => [$city->id],
                'locations' => [$location->id],
                'start' => '2026-06-07',
                'end' => '2026-06-07',
                'includeWeeklyVerse' => false,
            ]);
        $newsletterResponse->assertOk()
            ->assertSee('Newsletter-Ad-Text')
            ->assertDontSee('Newsletter-Morgen-Ad-Text');

        $announcementMain = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 10:00:00', 'Europe/Berlin')->utc(),
            'title' => 'BekanntgabenHaupt',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        $announcementSameDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-07 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'BekanntgabenHeute',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $announcementSameDay->id,
            'slug' => 'bekanntgaben',
            'offset' => 0,
            'ad_text' => 'Bekanntgaben-Ad-Text',
        ]);
        $announcementNextDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-08 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'BekanntgabenMorgen',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $announcementNextDay->id,
            'slug' => 'bekanntgaben',
            'offset' => 0,
            'ad_text' => 'Bekanntgaben-Morgen-Ad-Text',
        ]);
        $announcements = new Announcements($announcementMain, $city);
        $featuredTitles = $announcements->getFeaturedEvents()->map(
            static function (Occurence $occurrence): string {
                $event = $occurrence->event;
                if (! $event instanceof Service) {
                    return '';
                }
                $title = $event->getAttribute('title');

                return is_scalar($title) ? (string) $title : '';
            },
        )->all();
        self::assertContains('BekanntgabenHeute', $featuredTitles);
        self::assertNotContains('BekanntgabenMorgen', $featuredTitles);
        self::assertStringContainsString('BekanntgabenHeute', $announcements->getFeaturedEventsText());

        $embedSameDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-01 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'EmbedHeute',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $embedSameDay->id,
            'slug' => 'newsletter',
            'offset' => 0,
            'ad_text' => 'Embed-Ad-Text',
        ]);
        $embedNextDay = Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2026-06-02 14:00:00', 'Europe/Berlin')->utc(),
            'title' => 'EmbedMorgen',
            'hidden' => false,
            'event_class' => 'service',
        ]);
        AdConfig::factory()->createOne([
            'service_id' => $embedNextDay->id,
            'slug' => 'newsletter',
            'offset' => 0,
            'ad_text' => 'Embed-Morgen-Ad-Text',
        ]);
        $embedUrl = URL::signedRoute('embed.report', [
            'report' => 'WebBuilder',
            'cities' => [(string) $city->id],
            'eventClass' => 'service',
            'template' => 'neo.event-ul',
            'maxDays' => 10,
            'limit' => 10,
            'adChannelCode' => 'newsletter',
        ]);
        $this->get($embedUrl.'&cors-origin='.urlencode('https://embed.example.org'))
            ->assertOk()
            ->assertSee('EmbedHeute')
            ->assertDontSee('EmbedMorgen');
    }

    /**
     * Prüft, dass Embeds Serienmaster vor dem angefragten Zeitraum berücksichtigen.
     */
    public function test_embeds_include_series_whose_master_starts_before_query_range(): void
    {
        $city = City::factory()->createOne(['name' => 'Langstadt']);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        Service::factory()->createOne([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => CarbonImmutable::parse('2024-01-07 10:00:00', 'Europe/Berlin')->utc(),
            'rrule' => 'FREQ=WEEKLY;UNTIL=20271231T225959Z',
            'title' => 'LangserieGD',
            'hidden' => false,
            'event_class' => 'service',
        ]);

        $this->get(route('embed.table-cities', [
            'ids' => (string) $city->id,
            'limit' => 5,
            'title' => 'Langserientabelle',
        ]))->assertOk()
            ->assertSee('LangserieGD');

        $embedUrl = URL::signedRoute('embed.report', [
            'report' => 'WebBuilder',
            'cities' => [(string) $city->id],
            'eventClass' => 'service',
            'template' => 'neo.event-ul',
            'maxDays' => 10,
            'limit' => 10,
        ]);
        $this->get($embedUrl.'&cors-origin='.urlencode('https://embed.example.org'))
            ->assertOk()
            ->assertSee('LangserieGD');
    }
}
