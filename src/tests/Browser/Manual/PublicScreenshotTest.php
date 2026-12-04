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

namespace Tests\Browser\Manual;

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Rites\Baptism;
use App\Models\Service;
use Facebook\WebDriver\Exception\TimeoutException;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;

class PublicScreenshotTest extends ManualScreenshotTestCase
{
    /**
     * Längere Wartezeit für die öffentliche Opfererfassung.
     *
     * Der signierte Aufruf lädt auf langsameren CI-Runnern deutlich später als
     * die übrigen Manual-Seiten; die Screenshots bleiben inhaltlich unverändert.
     */
    private const OFFERING_RENDER_TIMEOUT_SECONDS = 90;

    protected City $city;

    protected Service $service;

    protected Service $offeringService;

    protected Baptism $baptism;

    protected User $pastor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = City::factory()->create(['name' => 'Mustergemeinde']);
        $this->pastor = User::factory()->create([
            'first_name' => 'Martina',
            'last_name' => 'Muster',
            'email' => 'martina.muster@example.test',
        ]);
        $this->pastor->cities()->attach($this->city->id, ['permission' => 'w']);
        $this->pastor->homeCities()->attach($this->city->id);

        $this->service = Service::factory()->create([
            'city_id' => $this->city->id,
            'date' => now()->addDays(14),
            'time' => '10:00:00',
            'description' => 'Familiengottesdienst mit Kinderkirche',
            'cc' => 1,
            'cc_lesson' => 'Der barmherzige Samariter',
            'youtube_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);
        $this->service->participants()->attach($this->pastor->id, ['category' => 'P']);

        $this->offeringService = Service::factory()->create([
            'city_id' => $this->city->id,
            'date' => now()->setTime(10, 30),
            'time' => '10:30:00',
            'title' => 'Gottesdienst',
            'description' => 'Gottesdienst',
            'offering_goal' => 'Eigene Gemeinde',
            'offering_amount' => '',
        ]);

        $this->baptism = Baptism::create([
            'service_id' => $this->service->id,
            'city_id' => $this->city->id,
            'candidate_name' => 'Mika Mustermann',
            'candidate_address' => 'Musterweg 5',
            'candidate_zip' => '70173',
            'candidate_city' => 'Musterstadt',
            'candidate_email' => 'familie@example.test',
            'candidate_phone' => '0711 123456',
            'first_contact_with' => $this->pastor->fullName(),
            'first_contact_on' => now()->format('Y-m-d'),
            'appointment' => now()->addDays(3)->format('Y-m-d H:i:s'),
            'needs_dimissorial' => 1,
            'registered' => 0,
            'signed' => 0,
            'docs_ready' => 0,
            'docs_where' => '',
        ]);
    }

    public function test_capture_public_childrens_church(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('cc-public', $this->city->name))
                ->pause(800);
            $this->captureCurrentManualScreenshot($browser, 'oeffentlich-kinderkirche');
        });
    }

    /**
     * Erzeugt den Screenshot der öffentlich erreichbaren Dimissoriale.
     */
    public function test_capture_public_dimissorial(): void
    {
        $url = URL::signedRoute('dimissorial.show', ['type' => 'taufe', 'id' => $this->baptism->id]);
        $this->browse(function (Browser $browser) use ($url): void {
            $browser->visit($url)
                ->pause(800);
            $this->captureCurrentManualScreenshot($browser, 'oeffentlich-dimissoriale');
        });
    }

    /**
     * Erzeugt den Screenshot der öffentlichen Dienstanfrage.
     */
    public function test_capture_public_ministry_request(): void
    {
        $url = URL::signedRoute('ministry.request', [
            'ministry' => 'P',
            'user' => $this->pastor->id,
            'services' => (string) $this->service->id,
            'sender' => $this->superAdminUser->id,
        ]);
        $this->browse(function (Browser $browser) use ($url): void {
            $browser->visit($url)
                ->pause(800);
            $this->captureCurrentManualScreenshot($browser, 'oeffentlich-dienstanfrage');
        });
    }

    public function test_capture_public_ministry_plan(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('ministry.plan', ['cityName' => $this->city->name, 'ministry' => 'P']))
                ->pause(800);
            $this->captureCurrentManualScreenshot($browser, 'oeffentlich-dienstplan');
        });
    }

    public function test_capture_public_info_page(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('what.is'))
                ->pause(800);
            $this->captureCurrentManualScreenshot($browser, 'oeffentlich-infoseite');
        });
    }

    /**
     * Erzeugt die Screenshots der öffentlichen Opfererfassung von der Auswahl bis zur Bestätigung.
     */
    public function test_capture_public_offering_entry(): void
    {
        $url = URL::signedRoute('offerings.public', ['city' => $this->city]);
        $this->browse(function (Browser $browser) use ($url): void {
            $step = 'Auswahl';
            try {
                $browser->visit($url)
                    ->waitFor('[data-testid="service-selection-view"]', self::OFFERING_RENDER_TIMEOUT_SECONDS)
                    ->pause(500);
                $this->captureCurrentManualScreenshot($browser, 'oeffentlich-opfererfassung-auswahl');

                $step = 'Eingabe';
                $browser->click('[data-testid="service-selector"]')
                    ->waitFor('[data-testid="offering-entry-view"]', self::OFFERING_RENDER_TIMEOUT_SECONDS)
                    ->pause(300);
                $this->captureCurrentManualScreenshot($browser, 'oeffentlich-opfererfassung-eingabe');

                $step = 'Bestaetigung';
                $browser->type('#offering-amount', '12,50')
                    ->click('[data-testid="save-offering"]')
                    ->waitFor('[data-testid="save-confirmation"]', self::OFFERING_RENDER_TIMEOUT_SECONDS)
                    ->pause(300);
                $this->captureCurrentManualScreenshot($browser, 'oeffentlich-opfererfassung-bestaetigung');
            } catch (TimeoutException $exception) {
                // Dusk ruft das Callback nicht sofort auf; geprüfte Timeouts müssen daher als Error weitergegeben werden.
                throw new \Error("Opfererfassung nicht rechtzeitig gerendert (Schritt: {$step}).", 0, $exception);
            }
        });
    }
}
