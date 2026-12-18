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
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Regression inventory for publicly reachable pages, feeds and embeds.
 */
class PublicLinksInventoryFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** Guest access to children's church HTML/PDF and unknown city handling. */
    public function test_public_childrens_church_html_and_pdf_are_available(): void
    {
        $city = City::factory()->create(['name' => 'Mustergemeinde']);
        $location = Location::factory()->create(['city_id' => $city->id]);
        Service::factory()->create([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'cc' => 1,
            'cc_lesson' => 'Der barmherzige Samariter',
            'cc_staff' => 'Team Muster',
        ]);

        $this->get(route('cc-public', $city->name))
            ->assertOk()
            ->assertSee('Kinderkirche Mustergemeinde')
            ->assertSee('Der barmherzige Samariter')
            ->assertSee(route('cc-public-pdf', $city->name), false)
            ->assertSee('Als PDF herunterladen');

        $pdf = $this->get(route('cc-public-pdf', $city->name));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->streamedContent());

        $this->get(route('cc-public', 'UnbekannteGemeinde'))
            ->assertRedirect(route('home'));
    }

    /** Guest access to the public ministry plan and hidden/past service boundaries. */
    public function test_public_ministry_plan_lists_upcoming_public_services(): void
    {
        $city = City::factory()->create(['name' => 'Dienstplanstadt']);
        $person = User::factory()->create();
        $upcoming = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDays(4)->setTime(10, 27),
            'hidden' => 0,
        ]);
        $upcoming->participants()->attach($person->id, ['category' => 'P']);
        $past = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->subDays(3)->setTime(9, 13),
            'hidden' => 0,
        ]);
        $past->participants()->attach($person->id, ['category' => 'P']);
        $hidden = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDays(7)->setTime(11, 41),
            'hidden' => 1,
        ]);
        $hidden->participants()->attach($person->id, ['category' => 'P']);

        $this->get(route('ministry.plan', ['cityName' => $city->name, 'ministry' => 'P']))
            ->assertOk()
            ->assertSee('Dienstplan P für Dienstplanstadt')
            ->assertSee(now()->addDays(4)->format('d.m.Y'))
            ->assertDontSee(now()->subDays(3)->format('d.m.Y'))
            ->assertDontSee(now()->addDays(7)->format('d.m.Y'));

        $this->get(route('ministry.plan', ['cityName' => 'Unbekannt', 'ministry' => 'P']))
            ->assertNotFound();
    }

    /** Guest access to the next-stream redirect including fallback and unsafe target rejection. */
    public function test_public_next_stream_redirects_only_to_safe_youtube_urls(): void
    {
        $futureCity = City::factory()->create(['name' => 'Streamstadt']);
        Service::factory()->create([
            'city_id' => $futureCity->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'youtube_url' => 'https://www.youtube.com/watch?v=abc123',
        ]);
        $this->get(route('service.nextstream', $futureCity->name))
            ->assertRedirect('https://www.youtube.com/watch?v=abc123');

        $fallbackCity = City::factory()->create(['name' => 'Rückblickstadt']);
        Service::factory()->create([
            'city_id' => $fallbackCity->id,
            'date' => now()->subDays(2)->setTime(10, 0),
            'youtube_url' => 'https://youtu.be/past123',
        ]);
        $this->get(route('service.nextstream', $fallbackCity->name))
            ->assertRedirect('https://youtu.be/past123');

        $unsafeCity = City::factory()->create(['name' => 'Unsicherstadt']);
        Service::factory()->create([
            'city_id' => $unsafeCity->id,
            'date' => now()->addDays(1)->setTime(10, 0),
            'youtube_url' => 'https://evil.example/watch?v=abc123',
        ]);
        $this->get(route('service.nextstream', $unsafeCity->name))->assertNotFound();
        $this->get(route('service.nextstream', 'Unbekannt'))->assertNotFound();
    }

    /** Guest access to the public info page and validation of the public contact form. */
    public function test_public_info_page_and_contact_form_validation_are_reachable(): void
    {
        $this->get(route('what.is'))
            ->assertOk()
            ->assertSee('Was ist der Pfarrplaner?');

        $this->post(route('contactForm.submit'), [])
            ->assertStatus(302)
            ->assertSessionHasErrors(['name', 'email', 'subject', 'message', 'g-recaptcha-response']);
    }

    /** Guest access to the public QR page, QR image route and podcast feed. */
    public function test_public_qr_page_and_podcast_feed_are_reachable(): void
    {
        $qrCity = City::factory()->create(['name' => 'Qrstadt']);
        $this->get(route('qr', $qrCity->name))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/City/QR')
                ->where('city.id', $qrCity->id));
        $this->get(route('qr', 'Unbekannt'))->assertNotFound();

        $podcastCity = City::factory()->create([
            'name' => 'Podcaststadt',
            'podcast_title' => 'Predigten Podcaststadt',
            'podcast_logo' => 'img/logo/pfarrplaner.png',
            'podcast_owner_name' => 'Pfarramt Podcaststadt',
            'podcast_owner_email' => 'pfarramt@example.test',
            'homepage' => 'https://podcaststadt.example',
        ]);
        Service::factory()->create([
            'city_id' => $podcastCity->id,
            'date' => now()->subWeek()->setTime(10, 0),
            'recording_url' => 'https://podcaststadt.example/audio.mp3',
        ]);
        $this->get(route('podcast', $podcastCity->name))
            ->assertOk()
            ->assertSee('<title>Predigten Podcaststadt</title>', false)
            ->assertSee('<rss', false);
        $this->get(route('podcast', 'Unbekannt'))->assertNotFound();
    }

    /** Guest access to the public mobile liturgy page. */
    public function test_public_liturgy_page_is_reachable_for_guests(): void
    {
        $city = City::factory()->create(['name' => 'Liturgiestadt']);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'description' => 'Öffentlicher Gottesdienst',
        ]);

        $this->get(route('service.publicLiturgy', $service->slug))
            ->assertOk()
            ->assertSee('Liturgiestadt');
    }

    /** Public embed routes render for guests while signed web-builder embeds reject unsigned calls. */
    public function test_public_embeds_render_and_signed_report_embed_rejects_unsigned_requests(): void
    {
        $city = City::factory()->create(['name' => 'Embedstadt']);
        $location = Location::factory()->create(['city_id' => $city->id]);
        Service::factory()->create([
            'city_id' => $city->id,
            'location_id' => $location->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'cc' => 1,
        ]);

        $this->get(route('embed.table-cities', [
            'ids' => (string) $city->id,
            'limit' => 5,
            'title' => 'Gottesdiensttabelle',
        ]))->assertOk()->assertSee('Gottesdiensttabelle');

        $this->get(route('embed.table-locations', [
            'ids' => (string) $location->id,
            'limit' => 5,
        ]))->assertOk();

        $this->get(route('embed.table-cc', [
            'ids' => (string) $city->id,
            'limit' => 5,
        ]))->assertOk();

        $this->get(route('embed.table-baptismalservices', [
            'ids' => (string) $city->id,
            'limit' => 5,
        ]))->assertOk();

        $this->get(route('embed.report', ['report' => 'WebBuilder']))->assertUnauthorized();

        $signedEmbed = URL::signedRoute('embed.report', [
            'report' => 'WebBuilder',
            'cities' => [(string) $city->id],
            'eventClass' => 'service',
            'template' => 'neo.services',
            'limit' => 5,
        ]);
        $this->get($signedEmbed.'&cors-origin='.urlencode('https://embed.example.org'))
            ->assertOk();
    }

    /** Token-protected iCalendar feeds work for guests and reject invalid tokens. */
    public function test_public_ical_feeds_require_valid_tokens_and_serve_calendar_data(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('Kalender-Feed', ['calendar:feed'])->plainTextToken;
        $city = City::factory()->create(['name' => 'Kalenderstadt']);
        Service::factory()->create([
            'city_id' => $city->id,
            'date' => now()->addDays(2)->setTime(10, 0),
            'hidden' => 0,
        ]);

        $export = $this->get(route('ical.export', [
            'user' => $user->id,
            'token' => $token,
            'key' => 'personalServices',
        ]));
        $export->assertOk();
        $this->assertStringContainsString('BEGIN:VCALENDAR', (string) $export->streamedContent());

        $allServices = $this->get(route('ical.export', [
            'user' => $user->id,
            'token' => $token,
            'key' => 'allServices',
            'cities' => (string) $city->id,
        ]));
        $allServices->assertOk();
        $this->assertStringContainsString('BEGIN:VCALENDAR', (string) $allServices->streamedContent());

        $this->get(route('ical.private', ['name' => $user->last_name, 'token' => $token]))
            ->assertOk()
            ->assertSee('BEGIN:VCALENDAR', false);

        $this->get(route('ical.absences', ['user' => $user->id, 'token' => $token]))
            ->assertOk()
            ->assertSee('BEGIN:VCALENDAR', false);

        $this->get(route('ical.export', [
            'user' => $user->id,
            'token' => 'invalid-token',
            'key' => 'personalServices',
        ]))->assertForbidden();
    }

    /** The QR image for public offerings stays authenticated; unsigned offerings pages stay forbidden. */
    public function test_public_offerings_qr_generation_endpoint_remains_authenticated(): void
    {
        $city = City::factory()->create();

        $this->get(route('offerings.qr', ['city' => $city]))
            ->assertRedirect(route('login'));

        $this->get(route('offerings.public', ['city' => $city]))
            ->assertForbidden();
    }
}
