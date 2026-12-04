<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $
 */

namespace Tests\Feature;

use App\Http\Middleware\ForceDomain;
use App\Models\OfferingSettlement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\OfferingSettlementFinalizer;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Negative authorization and IDOR checks for offering settlement downloads and revisions.
 */
class SecurityOfferingSettlementAccessFeatureTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    /**
     * Isolate the request pipeline and the filesystem from the development environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ForceDomain::class);
        Storage::fake();
    }

    /**
     * Create a finalized settlement for a service of the given city.
     *
     * @param  City  $city  City owning the service.
     * @return array{service: Service, settlement: OfferingSettlement} Finalized service and settlement.
     */
    private function finalizedSettlementFor(City $city): array
    {
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'offering_amount' => '12.50',
            'offerings_counter1' => 'Anna',
            'offerings_counter2' => '',
        ]);
        $finalizer = new OfferingSettlementFinalizer(
            app('App\\Services\\OfferingSignatureService'),
            static function (Service $service, OfferingSettlement $settlement): string {
                self::assertEquals($service->getKey(), $settlement->service_id);

                return 'archived-pdf';
            },
        );
        $settlement = $finalizer->finalize($service, [['name' => 'Anna', 'image' => self::PNG]]);

        return ['service' => $service, 'settlement' => $settlement];
    }

    /**
     * Guests are sent to the login route before a settlement can be downloaded.
     */
    public function test_guest_is_redirected_to_login_when_downloading_settlement(): void
    {
        ['settlement' => $settlement] = $this->finalizedSettlementFor(City::factory()->create());

        $this->get(route('offerings.settlement.download', ['offeringSettlement' => $settlement]))
            ->assertRedirect(route('login'));
    }

    /**
     * A user with permission for another city cannot download a foreign settlement.
     */
    public function test_user_without_city_permission_cannot_download_settlement(): void
    {
        $city = City::factory()->create();
        $foreignCity = City::factory()->create();
        ['settlement' => $settlement] = $this->finalizedSettlementFor($city);
        $user = User::factory()->create();
        $user->cities()->attach($foreignCity->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->get(route('offerings.settlement.download', ['offeringSettlement' => $settlement]))
            ->assertForbidden();
    }

    /**
     * A user with permission for the settlement's city may download the archived PDF.
     */
    public function test_user_with_city_permission_can_download_settlement(): void
    {
        $city = City::factory()->create();
        ['settlement' => $settlement] = $this->finalizedSettlementFor($city);
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->get(route('offerings.settlement.download', ['offeringSettlement' => $settlement]))
            ->assertOk();
    }

    /**
     * A city-scoped administrator cannot open a revision for a foreign service.
     */
    public function test_user_without_city_permission_cannot_create_revision(): void
    {
        $city = City::factory()->create();
        $foreignCity = City::factory()->create();
        ['service' => $service] = $this->finalizedSettlementFor($city);
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_ADMIN);
        $user->cities()->attach($foreignCity->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->post(route('offerings.settlement.revision', ['service' => $service]), [
                'reason' => 'Zählername war falsch erfasst.',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('offering_settlement_corrections', 0);
    }

    /**
     * A city-scoped administrator may open a revision for a service in their city.
     */
    public function test_user_with_city_permission_can_create_revision(): void
    {
        $city = City::factory()->create();
        ['service' => $service] = $this->finalizedSettlementFor($city);
        $user = User::factory()->create();
        $user->assignRole(RoleService::ROLE_ADMIN);
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->post(route('offerings.settlement.revision', ['service' => $service]), [
                'reason' => 'Zählername war falsch erfasst.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('offering_settlement_corrections', [
            'service_id' => $service->id,
            'user_id' => $user->id,
        ]);
    }

    /**
     * A settlement whose PDF hash no longer matches the stored PDF is rejected.
     */
    public function test_tampered_settlement_download_is_rejected(): void
    {
        $city = City::factory()->create();
        ['settlement' => $settlement] = $this->finalizedSettlementFor($city);
        $settlement->update(['pdf_hash' => hash('sha256', 'manipulated')]);
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'w']);

        $this->actingAs($user)
            ->get(route('offerings.settlement.download', ['offeringSettlement' => $settlement]))
            ->assertStatus(409);
    }
}
