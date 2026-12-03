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

use App\Http\Resources\CityResource;
use App\Models\People\User;
use App\Models\Places\City;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Prüft, dass Integrationsgeheimnisse einer Gemeinde keine Ausgabepfade erreichen. */
final class CitySecretExposureFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Namen und Werte der Geheimnisse, deren Offenlegung verhindert werden muss.
     *
     * @return array<string, string> Feldname bis geheimer Testwert.
     */
    private static function secrets(): array
    {
        return [
            'google_auth_code' => self::marker('google_auth_code'),
            'google_access_token' => self::marker('google_access_token'),
            'google_refresh_token' => self::marker('google_refresh_token'),
            'communiapp_token' => self::marker('communiapp_token'),
            'konfiapp_apikey' => self::marker('konfiapp_apikey'),
            'op_customer_key' => self::marker('op_customer_key'),
            'op_customer_token' => self::marker('op_customer_token'),
        ];
    }

    /**
     * Erzeugt einen deterministischen, eindeutigen Testwert ohne Geheimnisformat.
     *
     * @param  string  $field  Feldname, für den der Testwert erzeugt wird.
     * @return string Eindeutiger Testmarker.
     */
    private static function marker(string $field): string
    {
        return 'test-marker-'.hash('sha256', $field);
    }

    /** Das Modell serialisiert gespeicherte Geheimnisse nicht, behält sie aber serverseitig. */
    public function test_model_array_and_resource_omit_all_integration_secrets(): void
    {
        $city = City::factory()->create(self::secrets());

        $modelArray = $city->toArray();
        $resourceArray = CityResource::make($city)->toArray(request());

        foreach (self::secrets() as $field => $secret) {
            self::assertArrayNotHasKey($field, $modelArray);
            self::assertArrayNotHasKey($field, $resourceArray);
            self::assertStringNotContainsString($secret, (string) json_encode($modelArray, JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString($secret, (string) json_encode($resourceArray, JSON_THROW_ON_ERROR));
        }

        self::assertSame(self::secrets()['google_refresh_token'], $city->google_refresh_token);
        self::assertTrue($resourceArray['hasGoogleToken']);
        self::assertTrue($resourceArray['hasKonfiAppKey']);
        self::assertTrue($resourceArray['hasCommuniAppToken']);
    }

    /** Die API-Liste gibt für Administrative keine Geheimnisse zurück. */
    public function test_api_index_does_not_expose_secrets_to_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        City::factory()->create(self::secrets());

        $response = $this->actingAs($admin)->getJson(route('api.cities.index'));

        $response->assertOk();
        $content = $response->getContent();
        self::assertIsString($content);
        foreach (self::secrets() as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
        $response->assertJsonFragment(['hasGoogleToken' => true]);
    }

    /** Die API-Liste gibt auch für reguläre Benutzer keine Geheimnisse fremder Gemeinden zurück. */
    public function test_api_index_does_not_expose_secrets_to_regular_user(): void
    {
        $user = User::factory()->create();
        $city = City::factory()->create(self::secrets());
        $user->cities()->attach($city->id);

        $response = $this->actingAs($user)->getJson(route('api.cities.index'));

        $response->assertOk();
        $content = $response->getContent();
        self::assertIsString($content);
        foreach (self::secrets() as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
    }

    /** Inertia-Props des Gemeinde-Editors enthalten keine Geheimnisse. */
    public function test_city_editor_inertia_props_do_not_expose_secrets(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);
        $city = City::factory()->create(self::secrets());

        $response = $this->actingAs($admin)->get(route('admin.city.edit', ['modelId' => $city->id]));

        $response->assertOk();
        $content = $response->getContent();
        self::assertIsString($content);
        foreach (self::secrets() as $secret) {
            self::assertStringNotContainsString($secret, $content);
        }
    }
}
