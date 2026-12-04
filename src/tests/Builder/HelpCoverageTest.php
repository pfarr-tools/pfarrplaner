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

class HelpCoverageTest extends TestCase
{
    /**
     * Ensure every named GET route has a matching page in the user manual.
     */
    public function test_all_get_routes_have_help_file(): void
    {
        /** @var array<string, list<\Illuminate\Routing\Route>> $routes */
        $routes = Route::getRoutes()->getRoutesByMethod();
        /** @var list<string> $routeKeys */
        $routeKeys = [];
        $manualRoot = config('manual.root');
        if (! is_string($manualRoot)) {
            $manualRoot = '';
        }
        ksort($routes);
        foreach ($routes['GET'] as $route) {
            $routeKey = $route->getAction('as');
            if (is_string($routeKey) && $routeKey !== '') {
                if (! file_exists($manualRoot.'/benutzerhandbuch/'.$routeKey.'.md')) {
                    $routeKeys[] = $routeKey;
                }
            }
        }
        if ($routeKeys !== []) {
            fwrite(STDERR, PHP_EOL);
            fwrite(STDERR, 'WARNING: The following routes have no associated page in the manual:'.PHP_EOL);
            fwrite(STDERR, implode(', ', $routeKeys).PHP_EOL);
            fwrite(STDERR, PHP_EOL);
        }
        $this->assertCount(0, $routeKeys);
    }
}
