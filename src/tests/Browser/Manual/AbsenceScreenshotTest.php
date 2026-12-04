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

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Poolmaster;
use App\Models\Places\City;
use Laravel\Dusk\Browser;

class AbsenceScreenshotTest extends ManualScreenshotTestCase
{
    protected Absence $absence;

    protected Pool $pool;

    protected Poolmaster $poolmaster;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superAdminUser->update([
            'manage_absences' => 1,
            'needs_replacement' => 1,
            'show_vacations_with_services' => 1,
        ]);
        $city = City::factory()->create(['name' => 'Musterstadt']);
        $this->superAdminUser->cities()->attach($city->id, ['permission' => 'w']);
        $this->superAdminUser->homeCities()->attach($city->id);

        $this->pool = Pool::factory()->create(['name' => 'Bestattungsvertretung']);
        $this->pool->cities()->attach($city->id);
        $this->pool->users()->attach($this->superAdminUser->id);
        $this->poolmaster = Poolmaster::factory()->create([
            'pool_id' => $this->pool->id,
            'user_id' => $this->superAdminUser->id,
            'start' => now()->startOfMonth(),
            'end' => now()->endOfMonth(),
        ]);

        $this->absence = Absence::factory()->create([
            'user_id' => $this->superAdminUser->id,
            'from' => now()->addDays(3)->startOfDay(),
            'to' => now()->addDays(9)->endOfDay(),
            'reason' => 'Urlaub',
        ]);
        Absence::factory()->count(2)->create(['user_id' => $this->superAdminUser->id]);
    }

    public function test_capture_absence_planner(): void
    {
        $this->browse(function (Browser $browser) {
            $this->captureManualScreenshot(
                $browser,
                route('absences.index'),
                'urlaubsplan-uebersicht',
                800
            );
        });
    }

    public function test_capture_absence_create_modal(): void
    {
        $this->browse(function (Browser $browser) {
            $this->captureManualScreenshot(
                $browser,
                route('absences.index'),
                'urlaubsplan-uebersicht',
                800
            );

            $this->openCreateAbsenceModal($browser);

            $this->captureCurrentManualElementScreenshot(
                $browser,
                '[data-dusk="absence-create-modal"] .modal-dialog',
                'urlaubsplan-abwesenheit-anlegen',
                400
            );
        });
    }

    public function test_capture_absence_editor_tabs(): void
    {
        $this->browse(function (Browser $browser) {
            $this->captureManualScreenshot(
                $browser,
                route('absence.edit', $this->absence->id),
                'urlaubsplan-editor-abwesenheit',
                800
            );
            $this->captureTab($browser, 'replacement', 'urlaubsplan-editor-vertretung');
            $this->captureTab($browser, 'attachments', 'urlaubsplan-editor-dateien');
        });
    }

    public function test_capture_poolmaster_create_modal(): void
    {
        $this->browse(function (Browser $browser) {
            $this->captureManualScreenshot(
                $browser,
                route('absences.index'),
                'urlaubsplan-uebersicht',
                800
            );

            $this->openCreatePoolmasterModal($browser);

            $this->captureCurrentManualElementScreenshot(
                $browser,
                '[data-dusk="poolmaster-create-modal"] .modal-dialog',
                'urlaubsplan-poolmaster-anlegen',
                400
            );
        });
    }

    public function test_capture_poolmaster_editor(): void
    {
        $this->browse(function (Browser $browser) {
            $this->captureManualScreenshot(
                $browser,
                route('admin.poolmaster.edit', ['modelId' => $this->poolmaster->id]),
                'urlaubsplan-poolmaster-editor',
                800
            );
        });
    }

    public function test_capture_pool_public_page(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit(route('pool.public', $this->pool->slug))
                ->pause(800)
                ->assertSourceHas('<body')
                ->assertDontSee('500')
                ->assertDontSee('Whoops');

            $this->captureCurrentManualScreenshot($browser, 'urlaubsplan-pool-oeffentlich', 800);
        });
    }

    /**
     * Öffnet den Dialog zum Anlegen einer Abwesenheit.
     *
     * @param  Browser  $browser  Browser, in dem der Dialog geöffnet wird.
     * @return void
     *
     * Wenn der Dialog nicht rechtzeitig erscheint, löst der Browser eine TimeoutException aus.
     */
    private function openCreateAbsenceModal(Browser $browser): void
    {
        $selector = '[data-dusk="create-absence-'.$this->superAdminUser->id.'"]';
        $browser->waitFor($selector, self::APP_RENDER_TIMEOUT_SECONDS)
            ->click($selector)
            ->waitForText('Neue Abwesenheit anlegen', self::APP_RENDER_TIMEOUT_SECONDS)
            ->assertSee('Neue Abwesenheit für')
            ->assertSee('Zeitraum');
    }

    /**
     * Öffnet den Dialog zum Anlegen eines Poolmaster-Einsatzes.
     *
     * @param  Browser  $browser  Browser, in dem der Dialog geöffnet wird.
     * @return void
     *
     * Wenn der Dialog nicht rechtzeitig erscheint, löst der Browser eine TimeoutException aus.
     */
    private function openCreatePoolmasterModal(Browser $browser): void
    {
        $selector = '[data-dusk="create-poolmaster-'.$this->superAdminUser->id.'"]';
        $browser->waitFor($selector, self::APP_RENDER_TIMEOUT_SECONDS)
            ->click($selector)
            ->waitForText('Poolmaster:in anlegen', self::APP_RENDER_TIMEOUT_SECONDS)
            ->assertSee('Neuen Poolmaster-Einsatz für')
            ->assertSee('Pool')
            ->assertSee('Zeitraum');
    }
}
