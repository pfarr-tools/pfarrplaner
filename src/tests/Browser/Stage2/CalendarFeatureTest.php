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

namespace Tests\Browser\Stage2;

use App\Models\Places\City;
use Closure;
use Laravel\Dusk\Browser;
use Tests\AbstractPageLoadTest;
use Tests\Browser\Pages\CalendarPage;

class CalendarFeatureTest extends AbstractPageLoadTest
{
    protected City $city;

    /**
     * Run a Dusk browser callback immediately.
     *
     * The callback is invoked right away, so WebDriver timeouts surface as
     * failures of the calling test instead of inside a deferred callable.
     *
     * @param  Closure(Browser): mixed  $callback  Browser interactions to perform.
     *
     * @param-immediately-invoked-callable $callback
     */
    private function browseImmediately(Closure $callback): void
    {
        $this->browse($callback);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->city = City::factory()->create();
        $this->superAdminUser->writableCities()->attach($this->city->id);
    }

    public function test_calendar_renders_without_error(): void
    {
        $this->browseImmediately(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new CalendarPage(2025, 1))
                ->assertDontSee('500')
                ->assertDontSee('Whoops');
        });
    }

    public function test_prev_month_button_navigates(): void
    {
        $this->browseImmediately(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new CalendarPage(2025, 6))
                ->waitFor('.mdi-chevron-left', 10)
                ->click('button .mdi-chevron-left')
                ->pause(500)
                ->assertDontSee('500')
                ->assertDontSee('Whoops');
        });
    }

    public function test_next_month_button_navigates(): void
    {
        $this->browseImmediately(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new CalendarPage(2025, 6))
                ->waitFor('.mdi-chevron-right', 10)
                ->click('button .mdi-chevron-right')
                ->pause(500)
                ->assertDontSee('500')
                ->assertDontSee('Whoops');
        });
    }

    public function test_month_dropdown_shows_month_names(): void
    {
        $this->browseImmediately(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new CalendarPage(2025, 6))
                ->waitFor('#app', 10)
                ->click('#btnGroupDrop1')
                ->waitFor('.dropdown-menu.show', 5)
                ->assertSee('Januar');
        });
    }
}
