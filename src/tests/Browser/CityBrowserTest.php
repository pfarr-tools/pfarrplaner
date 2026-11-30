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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace Tests\Browser;

use App\Models\People\User;
use App\Models\Places\City;
use Closure;
use Laravel\Dusk\Browser;
use Tests\AbstractModelBrowserTest;

/**
 * Prüft die Administrationsansicht für Kirchengemeinden im Browser.
 *
 * @property User $testUser Im Setup angelegter Superadmin für Browser-Logins.
 */
class CityBrowserTest extends AbstractModelBrowserTest
{
    /** @var class-string<City> Modellklasse, deren Adminmodul geprüft wird. */
    protected $modelClass = City::class;

    /**
     * Führt den Browser-Callback direkt aus, damit Dusk-Ausnahmen weitergegeben werden.
     *
     * @param-immediately-invoked-callable $callback Auszuführender Browser-Callback.
     *
     * @return mixed Ergebnis des Callbacks.
     */
    public function browse(Closure $callback)
    {
        return parent::browse($callback);
    }

    public function test_has_admin_module()
    {
        $city = City::factory()->create(['name' => 'Testkirchengemeinde']);

        $this->browse(function (Browser $browser) {
            $browser->loginAs($this->testUser, 'web')
                ->visit(route('admin.index'))
                ->waitFor('#app', 10)
                ->assertDontSee('500')
                ->assertDontSee('Whoops')
                ->assertDontSee('404')
                ->assertSee('Testkirchengemeinde');
        });
    }
}
