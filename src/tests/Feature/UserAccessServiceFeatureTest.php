<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Feature;

use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use App\Services\UserAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prüft die ausgelagerte Gemeindeberechtigungs- und Zugriffslogik.
 */
class UserAccessServiceFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Prüft Berechtigungsstufe, Verwaltungsprüfung und Aktualisierung.
     */
    public function test_city_permissions_and_admin_checks_are_preserved(): void
    {
        $city = City::factory()->create();
        $subject = User::factory()->create();
        $admin = User::factory()->create();
        $admin->cities()->attach($city->id, ['permission' => 'a']);
        $subject->homeCities()->attach($city->id);
        $subject->cities()->attach($city->id, ['permission' => 'w']);
        $subject->refresh();
        $access = app(UserAccessService::class);

        self::assertSame('w', $access->permissionForCity($subject, $city));
        self::assertSame('w', $access->permissionForCity($subject, $city->id));
        self::assertNull($access->permissionForCity($subject, 999999));
        self::assertTrue($access->administeredBy($subject, $admin));
        self::assertSame('w', $subject->permissionForCity($city));
        self::assertTrue($subject->administeredBy($admin));

        $access->updateCityPermissions($subject, [$city->id => 'w'], $admin);
        self::assertSame('w', $subject->cities()->where('cities.id', $city->id)->first()?->pivot->permission);
    }

    /**
     * Prüft die Schreibrechte für Superadministratoren.
     */
    public function test_super_admin_can_access_all_cities(): void
    {
        $cityA = City::factory()->create();
        $cityB = City::factory()->create();
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $this->actingAs($user);

        $writable = app(UserAccessService::class)->writableCities($user);
        self::assertTrue($writable->contains('id', $cityA->id));
        self::assertTrue($writable->contains('id', $cityB->id));
        self::assertTrue($user->writableCities->contains('id', $cityA->id));
    }
}
