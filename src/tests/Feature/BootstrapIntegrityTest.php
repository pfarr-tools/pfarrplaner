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

namespace Tests\Feature;

use App\Exceptions\Handler;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use ReflectionClass;
use Tests\TestCase;

class BootstrapIntegrityTest extends TestCase
{
    /** Verify that the web route file was loaded during application bootstrap. */
    public function test_web_routes_are_loaded(): void
    {
        $this->assertTrue(Route::has('login'), 'Route "login" not registered');
    }

    /** Verify that the broadcasting authentication endpoint is registered. */
    public function test_broadcast_auth_route_is_loaded(): void
    {
        $this->assertTrue(
            collect(Route::getRoutes()->getRoutes())->contains(
                fn (RouteDefinition $route) => $route->uri() === 'broadcasting/auth'
                    && in_array('POST', $route->methods(), true)
            ),
            'Broadcast auth route not registered'
        );
    }

    /** Verify that at least one API route was registered during bootstrap. */
    public function test_api_routes_are_loaded(): void
    {
        $routes = Route::getRoutes();
        $apiRoutes = collect($routes->getRoutes())
            ->filter(fn (RouteDefinition $r) => str_starts_with($r->getName() ?? '', 'api.'));

        $this->assertGreaterThan(0, $apiRoutes->count(), 'No api.* routes registered');
    }

    /** Verify that the extranet middleware group is available to the router. */
    public function test_extranet_middleware_group_exists(): void
    {
        $router = app('router');
        $groups = $router->getMiddlewareGroups();
        $this->assertArrayHasKey('extranet', $groups, 'Middleware group "extranet" is not defined');
    }

    /** Verify that the console schedule contains the recurring maintenance commands. */
    public function test_scheduled_commands_are_registered(): void
    {
        // Bootstrap the console kernel so routes/console.php is loaded and schedule is populated
        $kernel = app(Kernel::class);
        $kernel->bootstrap();

        $events = app(\Illuminate\Console\Scheduling\Schedule::class)->events();
        $commands = collect($events)->map(fn (ScheduledEvent $e) => $e->command ?? '')->toArray();

        $this->assertTrue(
            collect($commands)->contains(fn (string $c) => str_contains($c, 'liturgy:get')),
            'liturgy:get is not scheduled'
        );
        $this->assertTrue(
            collect($commands)->contains(fn (string $c) => str_contains($c, 'cache:prune-stale-tags')),
            'cache:prune-stale-tags is not scheduled'
        );
    }

    /** Verify that every discovered integration command is registered in Artisan. */
    public function test_integration_commands_are_registered(): void
    {
        $registeredCommands = array_keys(Artisan::all());
        $integrationCommands = collect(glob(app_path('Integrations/*/Commands/*.php')) ?: [])
            ->map(function (string $path) {
                $relativePath = str_replace([app_path().'/', '.php', '/'], ['', '', '\\'], $path);
                /** @var class-string $class Fully qualified integration command class. */
                $class = 'App\\'.$relativePath;
                $reflection = new ReflectionClass($class);
                $signature = $reflection->getDefaultProperties()['signature'] ?? '';
                $signature = is_string($signature) ? $signature : '';

                return strtok($signature, ' ');
            })
            ->filter()
            ->values();

        $this->assertNotEmpty($integrationCommands, 'No integration commands found');

        foreach ($integrationCommands as $commandName) {
            $this->assertContains($commandName, $registeredCommands, "Integration command \"{$commandName}\" is not registered");
        }
    }

    /** Verify that the application's custom exception handler replaced the Laravel default. */
    public function test_custom_exception_handler_is_registered(): void
    {
        $handler = app(ExceptionHandler::class);
        $this->assertInstanceOf(Handler::class, $handler);
    }
}
