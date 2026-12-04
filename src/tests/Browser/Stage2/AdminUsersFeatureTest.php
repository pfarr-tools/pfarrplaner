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

use App\Models\People\User;
use Closure;
use Laravel\Dusk\Browser;
use Tests\AbstractPageLoadTest;
use Tests\Browser\Pages\UserEditorPage;

class AdminUsersFeatureTest extends AbstractPageLoadTest
{
    protected User $targetUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->targetUser = User::factory()->create();
    }

    /**
     * Führt die Browser-Schritte unmittelbar aus, damit Dusk-Timeouts nachvollziehbar weitergegeben werden.
     *
     * @param  Closure(Browser): void  $callback  Auszuführende Browser-Schritte.
     *
     * @param-immediately-invoked-callable $callback
     */
    private function runBrowserSteps(Closure $callback): void
    {
        $this->browse($callback);
    }

    public function test_users_index_lists_users(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(route('users.index'))
                ->waitFor('#app', 10)
                ->assertDontSee('500')
                ->assertSee((string) $this->targetUser->last_name);
        });
    }

    public function test_user_editor_renders_first_name_field(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new UserEditorPage($this->targetUser->id))
                ->waitFor('[name="first_name"]', 10)
                ->assertPresent('[name="first_name"]');
        });
    }

    public function test_user_editor_first_name_can_be_edited(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new UserEditorPage($this->targetUser->id))
                ->waitFor('[name="first_name"]', 10)
                ->clear('[name="first_name"]')
                ->type('[name="first_name"]', 'Geänderter')
                ->assertInputValue('[name="first_name"]', 'Geänderter');
        });
    }

    public function test_user_editor_email_field_present(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(new UserEditorPage($this->targetUser->id))
                ->waitFor('[name="email"]', 10)
                ->assertPresent('[name="email"]');
        });
    }

    public function test_user_create_form_renders_without_error(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(route('user.create'))
                ->waitFor('#app', 10)
                ->assertDontSee('500')
                ->assertDontSee('Whoops');
        });
    }

    /** Account setup exposes no password field and keeps the email login identity. */
    public function test_user_create_form_has_no_password_controls(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(route('user.create'))
                ->waitFor('#app', 10)
                ->assertDontSee('Anfangspasswort')
                ->assertDontSee('Passwort manuell festlegen')
                ->assertMissing('[name="password"]');
        });
    }

    public function test_duplicates_wizard_renders_without_error(): void
    {
        $this->runBrowserSteps(function (Browser $browser) {
            $browser->loginAs($this->superAdminUser, 'web')
                ->visit(route('users.duplicates'))
                ->waitFor('#app', 10)
                ->assertDontSee('500')
                ->assertDontSee('Whoops');
        });
    }
}
