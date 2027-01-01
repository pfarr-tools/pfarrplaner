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

use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class TabApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::findOrCreate(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM, 'web');
    }

    /**
     * @return void
     */
    public function test_tab_requires_auth()
    {
        $response = $this->getJson(route('api.tab', ['tab' => '0']));
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_tab_count_requires_auth()
    {
        $response = $this->getJson(route('api.tab.count', ['tab' => '0']));
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_tab_count_returns_structured_response()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id);
        // 'nextServices' maps to NextServicesHomeScreenTab which exists.
        $user->setSetting('homeScreenTabsConfig', ['tabs' => [['type' => 'nextServices', 'config' => ['mine' => 0]]]]);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => '0']));

        $response->assertOk();
        $response->assertJsonStructure(['key', 'count']);
    }

    /**
     * Eine fehlende Einstellung liefert einen leeren Reiter ohne PHP-Warnung.
     */
    public function test_tab_returns_empty_data_when_configuration_is_missing(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs(null, true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices1')
            ->assertJsonPath('data.filled', false)
            ->assertJsonPath('data.count', 0);
    }

    /**
     * Eine fehlende Einstellung liefert für den Zähler definiert 0.
     */
    public function test_tab_count_returns_zero_when_configuration_is_missing(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs(null, true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('key', 'predicantServices1')
            ->assertJsonPath('count', 0);
    }

    /**
     * Eine leere Reiterliste liefert einen leeren Reiter statt einer Warnung.
     */
    public function test_tab_returns_empty_data_for_empty_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices1')
            ->assertJsonPath('data.filled', false)
            ->assertJsonPath('data.count', 0);
    }

    /**
     * Eine leere Reiterliste liefert für den Zähler definiert 0.
     */
    public function test_tab_count_returns_zero_for_empty_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('key', 'predicantServices1')
            ->assertJsonPath('count', 0);
    }

    /**
     * Eine Lücke im Index liefert einen leeren Reiter statt einer Warnung.
     */
    public function test_tab_returns_empty_data_for_index_gap(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'nextServices', 'config' => ['mine' => 0]],
        ], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices1')
            ->assertJsonPath('data.filled', false)
            ->assertJsonPath('data.count', 0);
    }

    /**
     * Eine Lücke im Index liefert für den Zähler definiert 0.
     */
    public function test_tab_count_returns_zero_for_index_gap(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'nextServices', 'config' => ['mine' => 0]],
        ], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('key', 'predicantServices1')
            ->assertJsonPath('count', 0);
    }

    /**
     * Ein umgebauter Reiter am gleichen Index wird nicht unter fremdem Schlüssel ausgeliefert.
     */
    public function test_tab_returns_empty_data_for_outdated_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'nextServices', 'config' => ['mine' => 0]],
            1 => ['type' => 'funerals', 'config' => []],
        ], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices1')
            ->assertJsonPath('data.filled', false)
            ->assertJsonPath('data.count', 0);
    }

    /**
     * Ein umgebauter Reiter am gleichen Index liefert für den Zähler definiert 0.
     */
    public function test_tab_count_returns_zero_for_outdated_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'nextServices', 'config' => ['mine' => 0]],
            1 => ['type' => 'funerals', 'config' => []],
        ], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('key', 'predicantServices1')
            ->assertJsonPath('count', 0);
    }

    /**
     * Ein Schlüssel ohne Index wird nicht still auf den ersten Reiter abgebildet.
     */
    public function test_tab_returns_empty_data_for_key_without_index(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'predicantServices', 'config' => []],
        ], true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices')
            ->assertJsonPath('data.filled', false)
            ->assertJsonPath('data.count', 0);
    }

    /**
     * Ein gültiger Schlüssel liefert den konfigurierten Reiter mit seinem Index.
     */
    public function test_tab_returns_predicant_services_for_valid_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs($this->validTabs(), true);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('data.key', 'predicantServices1')
            ->assertJsonPath('data.index', 1)
            ->assertJsonPath('data.type', 'predicantServices')
            ->assertJsonPath('data.filled', true);
    }

    /**
     * Ein gültiger Schlüssel liefert die tatsächliche Anzahl offener Gottesdienste.
     */
    public function test_tab_count_returns_real_count_for_valid_configuration(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs($this->validTabs(), true);
        /** @var City $city */
        $city = $user->cities()->first();
        Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => true,
        ]);

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab.count', ['tab' => 'predicantServices1']))
            ->assertOk()
            ->assertJsonPath('key', 'predicantServices1')
            ->assertJsonPath('count', 1);
    }

    /**
     * Ein vorhandener, aber fehlerhafter Reiter bleibt als echter Fehler sichtbar.
     */
    public function test_tab_propagates_errors_for_broken_existing_definition(): void
    {
        $this->withoutExceptionHandling();
        $user = $this->userWithTabs([
            0 => ['type' => 'doesNotExist', 'config' => []],
        ], true);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Class not found: App\\HomeScreen\\Tabs\\DoesNotExistHomeScreenTab');

        $this->actingAs($user, 'api')
            ->getJson(route('api.tab', ['tab' => 'doesNotExist0']));
    }

    /**
     * Erzeugt eine gültige Konfiguration mit dem Prädikanten-Reiter an Index 1.
     *
     * @return list<array<string, mixed>> Reiterdefinitionen der Startseite.
     */
    private function validTabs(): array
    {
        return [
            0 => ['type' => 'nextServices', 'config' => ['mine' => 0]],
            1 => ['type' => 'predicantServices', 'config' => ['cities' => []]],
        ];
    }

    /**
     * Erzeugt einen Benutzer mit sichtbarer Gemeinde und optionaler Reiterkonfiguration.
     *
     * @param  array<int, array<string, mixed>>|null  $tabs  Reiterdefinitionen oder null bei fehlender Einstellung.
     * @param  bool  $predicant  Ob dem Benutzer die Prädikantenrolle zugewiesen wird.
     * @return User Benutzer mit vorbereiteten Einstellungen.
     */
    private function userWithTabs(?array $tabs, bool $predicant = false): User
    {
        $user = User::factory()->create();
        $city = City::factory()->create();
        $user->cities()->attach($city->id);
        if ($predicant) {
            $user->assignRole(RoleService::ROLE_PREDICANT);
            $user->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        }
        if ($tabs !== null) {
            $user->setSetting('homeScreenTabsConfig', ['tabs' => $tabs]);
        }

        return $user;
    }
}
