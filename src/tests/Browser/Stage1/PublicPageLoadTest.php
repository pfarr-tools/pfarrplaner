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

namespace Tests\Browser\Stage1;

use App\Models\Places\City;
use Illuminate\Support\Facades\URL;
use Laravel\Dusk\Browser;
use Tests\AbstractPageLoadTest;

class PublicPageLoadTest extends AbstractPageLoadTest
{
    protected City $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = City::factory()->create();
    }

    /**
     * The QR page is public (no auth middleware) — visit without loginAs.
     */
    public function test_city_qr_loads(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->assertQrPageLoads($browser);
        });
    }

    /**
     * Prüft, dass die öffentliche QR-Seite ohne Anmeldung geladen wird.
     *
     * @param  Browser  $browser  Dusk-Browser für die Seitenprüfung.
     */
    protected function assertQrPageLoads(Browser $browser): void
    {
        $browser->visit(route('qr', $this->city->name))
            ->waitFor('#app', 10)
            ->assertSee($this->city->name)
            ->assertDontSee('Oops! An Error Occurred')
            ->assertDontSee('Whoops');
    }

    /**
     * Streaming troubleshooter requires a signed URL — generate one for the test.
     */
    public function test_streaming_troubleshooter_loads(): void
    {
        $signedUrl = URL::signedRoute('streaming.troubleshooter', ['city' => $this->city->name]);

        $this->browse(function (Browser $browser) use ($signedUrl) {
            $this->assertPageLoads($browser, $signedUrl);
        });
    }
}
