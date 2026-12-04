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

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityRouteAuditTest extends TestCase
{
    public function test_debug_routes_are_not_registered(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn (RouteDefinition $route) => $route->uri())->values();

        foreach (['_debug/needs-csrf', '_debug/form', 'test-node', 'panic', 'dash'] as $uri) {
            $this->assertFalse($uris->contains($uri), sprintf('Debug route "%s" must not be registered.', $uri));
        }

        $this->assertFalse($uris->contains('dgm'));
        $this->assertFalse($uris->contains('dgm/auth'));
        $this->assertFalse($uris->contains('ping/update'));
    }

    public function test_boost_and_telescope_routes_stay_disabled_by_default(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn (RouteDefinition $route) => $route->uri())->values();

        $this->assertCount(0, $uris->filter(fn (string $uri) => str_starts_with($uri, '_boost')));
        $this->assertCount(0, $uris->filter(fn (string $uri) => str_starts_with($uri, 'telescope')));
    }

    public function test_only_approved_public_mutation_routes_exist(): void
    {
        $allowed = collect([
            '.well-known/caldav',
            'csrf-cookie',
            'anfrage/{ministry}/{user}/{services}/{sender?}',
            'dimissoriale/{type}/{id}',
            'kontaktformular',
            'liturgie/{service:slug}/download/{key}',
            '_ignition/execute-solution',
            '_ignition/update-config',
        ])->sort()->values()->all();

        $routes = collect($this->routeList());

        $actual = $routes
            ->filter(function (array $route) {
                $methods = collect(explode('|', $route['method']));
                if ($methods->intersect(['POST', 'PUT', 'PATCH', 'DELETE'])->isEmpty()) {
                    return false;
                }

                return ! $this->hasAuthenticationMiddleware(collect($route['middleware'] ?? []));
            })
            ->map(fn (array $route) => $route['uri'])
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame($allowed, $actual);
    }

    public function test_sensitive_state_changes_are_not_exposed_via_get_routes(): void
    {
        $routes = collect($this->routeList());

        $sensitiveUris = collect([
            'apiToken',
            'logout',
            'patch/{patch}',
            'admin/benutzer/login-als/{user}',
            'benutzer/zurueck-zu-admin',
        ]);

        $violations = $routes
            ->filter(function (array $route) use ($sensitiveUris) {
                return $sensitiveUris->contains($route['uri'])
                    && collect(explode('|', $route['method']))->contains('GET');
            })
            ->pluck('uri')
            ->values()
            ->all();

        $this->assertSame([], $violations);
    }

    public function test_vacation_embed_requires_authentication(): void
    {
        $routes = collect($this->routeList());

        $route = $routes->firstWhere('uri', 'user/embed/vacations/{user}');

        $this->assertNotNull($route);
        $this->assertTrue($this->hasAuthenticationMiddleware(collect($route['middleware'] ?? [])));
    }

    public function test_dav_routes_do_not_use_csrf_protection(): void
    {
        $route = Route::getRoutes()->getByName('sabre.dav');

        $this->assertNotNull($route);
        $this->assertContains(
            PreventRequestForgery::class,
            $route->excludedMiddleware()
        );
        $this->assertNotContains('auth.basic', $route->middleware());
    }

    /**
     * Read the JSON output of the Artisan route listing as typed rows.
     *
     * @return list<array{method: string, uri: string, middleware?: list<string>}>
     */
    private function routeList(): array
    {
        Artisan::call('route:list', ['--json' => true]);
        $decoded = json_decode(Artisan::output(), true);
        self::assertIsArray($decoded);

        /** @var list<array{method: string, uri: string, middleware?: list<string>}> $decoded */
        return $decoded;
    }

    /**
     * Check whether the given middleware list contains an authentication guard.
     *
     * @param  Collection<int, string>  $middleware
     */
    protected function hasAuthenticationMiddleware(Collection $middleware): bool
    {
        return $middleware->contains(function (string $item): bool {
            return str_contains($item, 'Authenticate')
                || str_contains($item, 'auth')
                || str_contains($item, 'auth:api')
                || str_contains($item, 'auth:sanctum');
        });
    }
}
