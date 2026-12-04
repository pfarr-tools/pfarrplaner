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

use Facebook\WebDriver\Exception\TimeoutException;
use Laravel\Dusk\Browser;

class AuthScreenshotTest extends ManualScreenshotTestCase
{
    public function test_capture_login_page(): void
    {
        $this->browse(function (Browser $browser): void {
            try {
                // Visit as unauthenticated user
                $browser->visit(route('login'))
                    ->waitFor('#app', 10)
                    ->pause(500);

                $duskName = 'manual-login';
                $browser->screenshot($duskName);
                $src = base_path('tests/Browser/screenshots/'.$duskName.'.png');
                if (file_exists($src)) {
                    copy($src, $this->screenshotDir.'/login.png');
                }
            } catch (TimeoutException $exception) {
                // Dusk ruft das Callback nicht sofort auf; geprüfte Timeouts müssen daher als Error weitergegeben werden.
                throw new \Error('Login-Screenshot nicht rechtzeitig gerendert.', 0, $exception);
            }
        });
    }
}
