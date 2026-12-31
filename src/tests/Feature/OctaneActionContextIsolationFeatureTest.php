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

use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Prüft die Isolation aufeinanderfolgender Akteure in einem langlebigen Worker.
 */
class OctaneActionContextIsolationFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", '{}');
        }
        Storage::put('liturgy/.json', '{}');
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['gd-bearbeiten', 'gd-allgemein-bearbeiten'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
    }

    public function test_shared_action_instance_does_not_leak_authorization_between_actors(): void
    {
        $city = City::factory()->createOne();
        $service = Service::factory()->createOne(['city_id' => $city->id, 'description' => 'Ausgang']);
        $authorized = User::factory()->createOne();
        $authorized->givePermissionTo(['gd-bearbeiten', 'gd-allgemein-bearbeiten']);
        $authorized->writableCities()->attach($city->id);
        $unauthorized = User::factory()->createOne();

        $action = app(UpdateServiceAction::class);
        $action->update($authorized, $service, UpdateServiceData::fromArray(['description' => 'Durch A']));
        $fresh = $service->fresh();
        self::assertNotNull($fresh);
        self::assertSame('Durch A', $fresh->description);

        try {
            $action->update($unauthorized, $fresh, UpdateServiceData::fromArray(['description' => 'Durch B']));
            self::fail('Unbefugter Akteur wurde nicht abgelehnt.');
        } catch (AuthorizationException) {
            $unchanged = $fresh->fresh();
            self::assertNotNull($unchanged);
            self::assertSame('Durch A', $unchanged->description);
        }

        self::assertNull(Auth::user());
    }
}
