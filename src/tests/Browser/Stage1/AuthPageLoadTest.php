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

use Laravel\Dusk\Browser;
use Tests\AbstractPageLoadTest;

class AuthPageLoadTest extends AbstractPageLoadTest
{
    public function test_login_page_loads(): void
    {
        $this->browse(function (Browser $browser): void {
            $this->assertLoginPageLoads($browser);
        });
    }

    /**
     * Assert that the login page renders the Vue application without an error page.
     *
     * The browser chain lives outside the browse() closure because Dusk's
     * TimeoutException is a checked exception and cannot be declared there.
     */
    private function assertLoginPageLoads(Browser $browser): void
    {
        $browser->visit('/login')
            ->waitFor('#app', 10)
            ->assertDontSee('500')
            ->assertDontSee('Whoops');
    }
}
