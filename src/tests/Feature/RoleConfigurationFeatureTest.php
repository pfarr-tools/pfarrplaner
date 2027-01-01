<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Feature;

use App\Services\RoleConfigurationSynchronizer;
use App\Services\RoleService;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\PendingCommand;
use Mockery\Expectation;
use Mockery\MockInterface;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleConfigurationFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_configuration_contains_all_roles_and_permissions(): void
    {
        /** @var array{guard: string, permissions: list<string>, roles: array<string, list<string>>} $configuration Rollenkonfiguration der Anwendung. */
        $configuration = config('roles');

        $this->assertSame('web', $configuration['guard']);
        $this->assertArrayHasKey(RoleService::ROLE_SUPER_ADMIN, $configuration['roles']);
        $this->assertArrayHasKey(RoleService::ROLE_ADMIN, $configuration['roles']);
        $this->assertArrayHasKey(RoleService::ROLE_PASTOR, $configuration['roles']);
        $this->assertArrayHasKey(RoleService::ROLE_PREDICANT, $configuration['roles']);
        $this->assertContains('gd-kasualien-nur-statistik', $configuration['permissions']);
        $this->assertContains('rollen-bearbeiten', $configuration['permissions']);
        $this->assertContains('pfarrer_urlaub_lesen', $configuration['permissions']);
        $this->assertContains('pfarrer_urlaub_lesen', $configuration['roles']['Gemeindesekretär:in']);
        foreach ([
            RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM,
            RoleService::PERMISSION_LEAVE_POOLS_EDIT,
            RoleService::PERMISSION_MAINTENANCE_PATCH,
            RoleService::PERMISSION_DUPLICATE_USERS_MANAGE,
        ] as $permission) {
            $this->assertContains($permission, $configuration['permissions']);
        }
        $this->assertContains(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM, $configuration['roles'][RoleService::ROLE_PREDICANT]);
        $this->assertContains(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM, $configuration['roles'][RoleService::ROLE_WORSHIP_EDITOR]);
        $this->assertContains(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM, $configuration['roles'][RoleService::ROLE_PASTOR]);
        $this->assertContains(RoleService::PERMISSION_LEAVE_POOLS_EDIT, $configuration['roles'][RoleService::ROLE_PASTOR]);
        $this->assertContains(RoleService::PERMISSION_LEAVE_POOLS_EDIT, $configuration['roles'][RoleService::ROLE_ADMIN]);
        $this->assertContains(RoleService::PERMISSION_LEAVE_POOLS_EDIT, $configuration['roles'][RoleService::ROLE_SUPER_ADMIN]);
        $this->assertContains(RoleService::PERMISSION_MAINTENANCE_PATCH, $configuration['roles'][RoleService::ROLE_ADMIN]);
        $this->assertContains(RoleService::PERMISSION_MAINTENANCE_PATCH, $configuration['roles'][RoleService::ROLE_SUPER_ADMIN]);
        $this->assertContains(RoleService::PERMISSION_DUPLICATE_USERS_MANAGE, $configuration['roles'][RoleService::ROLE_SUPER_ADMIN]);
    }

    public function test_sync_is_idempotent_and_keeps_unconfigured_records(): void
    {
        Role::query()->delete();
        Permission::query()->delete();
        Permission::create(['name' => 'legacy-permission', 'guard_name' => 'web']);
        Role::create(['name' => 'Legacy Rolle', 'guard_name' => 'web']);

        $synchronizer = app(RoleConfigurationSynchronizer::class);

        $first = $synchronizer->synchronize();
        $second = $synchronizer->synchronize();

        $this->assertGreaterThan(0, $first->created);
        $this->assertSame(0, $second->created);
        $this->assertDatabaseHas('roles', ['name' => 'Legacy Rolle']);
        $this->assertDatabaseHas('permissions', ['name' => 'legacy-permission']);
        $this->assertDatabaseHas('permissions', ['name' => 'gd-kasualien-nur-statistik']);
        $this->assertDatabaseHas('permissions', ['name' => RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM]);
        $this->assertDatabaseHas('permissions', ['name' => RoleService::PERMISSION_LEAVE_POOLS_EDIT]);
    }

    public function test_dry_run_does_not_change_the_database(): void
    {
        Role::query()->delete();
        Permission::query()->delete();
        $synchronizer = app(RoleConfigurationSynchronizer::class);

        $result = $synchronizer->synchronize(true);

        $this->assertGreaterThan(0, $result->created);
        $this->assertDatabaseMissing('roles', ['name' => RoleService::ROLE_ADMIN]);
        $this->assertDatabaseMissing('permissions', ['name' => 'admin']);
    }

    public function test_sync_resets_the_permission_cache(): void
    {
        /** @var PermissionRegistrar&MockInterface $registrar Gemockter Registrar mit dem erwarteten Vertrag. */
        $registrar = \Mockery::mock(PermissionRegistrar::class);
        /** @var Expectation $expectation Erwartung an den Cache-Reset. */
        $expectation = $registrar->shouldReceive('forgetCachedPermissions');
        $expectation->once();

        (new RoleConfigurationSynchronizer($registrar))->synchronize();
    }

    public function test_sync_command_supports_dry_run(): void
    {
        Role::query()->delete();
        Permission::query()->delete();

        /** @var PendingCommand $command Ausgeführter Artisan-Befehl. */
        $command = $this->artisan('roles:sync', ['--dry-run' => true]);
        $command->expectsOutput('Vorschau: Rollen und Berechtigungen abgeglichen.')
            ->expectsOutputToContain('Rolle: Administrator:in')
            ->assertExitCode(0);
    }

    public function test_sync_command_resets_the_permission_cache_during_dry_run(): void
    {
        Role::query()->delete();
        Permission::query()->delete();

        /** @var Repository&MockInterface $cache Gemockter Cache-Speicher für die Existenzprüfung des Befehls. */
        $cache = \Mockery::mock(Repository::class);
        /** @var Expectation $cacheExpectation Erwartung an die Existenzprüfung. */
        $cacheExpectation = $cache->shouldReceive('has');
        $cacheExpectation->once()->andReturn(false);

        /** @var PermissionRegistrar&MockInterface $registrar Gemockter Registrar mit dem erwarteten Vertrag. */
        $registrar = \Mockery::mock(PermissionRegistrar::class);
        $registrar->cacheKey = 'spatie.permission.cache';
        /** @var Expectation $repositoryExpectation Erwartung an den Cache-Speicher. */
        $repositoryExpectation = $registrar->shouldReceive('getCacheRepository');
        $repositoryExpectation->once()->andReturn($cache);
        /** @var Expectation $expectation Erwartung an den Cache-Reset. */
        $expectation = $registrar->shouldReceive('forgetCachedPermissions');
        $expectation->once()->andReturn(true);
        $this->app->instance(PermissionRegistrar::class, $registrar);

        /** @var PendingCommand $command Ausgeführter Artisan-Befehl. */
        $command = $this->artisan('roles:sync', ['--dry-run' => true]);
        $command->assertExitCode(0);
    }

    public function test_migrations_reset_the_permission_cache(): void
    {
        /** @var PermissionRegistrar&MockInterface $registrar Gemockter Registrar mit dem erwarteten Vertrag. */
        $registrar = \Mockery::mock(PermissionRegistrar::class);
        /** @var Expectation $expectation Erwartung an den Cache-Reset. */
        $expectation = $registrar->shouldReceive('forgetCachedPermissions');
        $expectation->once();
        $this->app->instance(PermissionRegistrar::class, $registrar);

        Event::dispatch(new MigrationsEnded('up'));
    }

    public function test_role_ui_routes_are_not_registered(): void
    {
        $this->assertFalse(Route::has('roles.index'));
        $this->assertFalse(Route::has('role.create'));
        $this->assertFalse(Route::has('role.edit'));
    }
}
