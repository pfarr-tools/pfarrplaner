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

namespace Tests\Builder;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TestCoverageTest extends TestCase
{
    /**
     * Prüft, ob für jede benannte Route mindestens ein Test existiert.
     */
    public function test_all_routes_have_tests(): void
    {
        $routes = Route::getRoutes()->getRoutesByName();
        ksort($routes);
        $tests = $this->getAllTests();
        foreach ($tests as $test) {
            $contents = file_get_contents($test);
            if ($contents === false) {
                continue;
            }
            preg_match_all('/route\(\'(.*?)\'/', $contents, $matches);
            foreach ($matches[1] as $match) {
                if (isset($routes[$match])) {
                    unset($routes[$match]);
                }
            }
        }
        if ($routes !== []) {
            fwrite(STDERR, PHP_EOL.'WARNING: The following routes have no test coverage:'.PHP_EOL);
            fwrite(STDERR, implode(', ', array_keys($routes)).PHP_EOL);
        }
        $this->assertCount(0, $routes);
    }

    /**
     * Sammelt die Dateipfade aller Unit- und Feature-Tests.
     *
     * @return list<string> Pfade der gefundenen Testdateien.
     */
    protected function getAllTests(): array
    {
        $tests = [];
        foreach (['Unit', 'Feature'] as $testType) {
            $files = glob(base_path('tests/'.$testType.'/*Test.php'));
            if ($files === false) {
                continue;
            }
            foreach ($files as $item) {
                $tests[] = $item;
            }
        }

        return $tests;
    }
}
