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
use App\Services\CalendarService;
use App\Services\LiturgyService;
use App\Services\RoleService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class CalendarApiFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // LiturgyService fetches liturgical calendar from storage; fake the disk to avoid external HTTP calls.
        Storage::fake();
        foreach (range((int) date('Y') - 2, (int) date('Y') + 2) as $year) {
            Storage::put("liturgy/{$year}.json", json_encode(['Tage' => []], JSON_THROW_ON_ERROR));
        }
        Storage::put('liturgy/.json', json_encode(['Tage' => []], JSON_THROW_ON_ERROR));

        $calendarsRef = new \ReflectionProperty(LiturgyService::class, 'calendars');
        $calendarsRef->setAccessible(true);
        $calendarsRef->setValue(null, []);

        foreach (['gd-bearbeiten', 'gd-allgemein-bearbeiten', 'gd-opfer-bearbeiten', RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }
    }

    /**
     * @return void
     */
    public function test_month_returns_calendar_data()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.month', ['date' => '2024-01']));

        $response->assertOk();
    }

    /**
     * @return void
     */
    public function test_month_embeds_compact_service_data_for_visible_cities()
    {
        $city = City::factory()->create(['name' => 'Musterstadt']);
        $relatedCity = City::factory()->create(['name' => 'Tochtergemeinde']);
        $user = User::factory()->create(['title' => null, 'first_name' => '0', 'last_name' => 'Beispiel']);
        $user->cities()->attach([$city->id, $relatedCity->id]);

        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2024-01-14 10:00:00',
            'title' => 'Abendgottesdienst',
            'cc' => 1,
            'cc_lesson' => 'Barmherzigkeit',
            'cc_staff' => 'Team A',
        ]);
        $service->participants()->attach($user->id, ['category' => 'P']);
        $service->relatedCities()->attach($relatedCity->id);
        $service->refresh();

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.month', ['date' => '2024-01']));

        $response->assertOk();
        $response->assertJsonPath('loadedDate', '2024-01');
        $response->assertJsonPath('data.2024-01-14.services.'.$city->id.'.0.id', $service->id);
        $response->assertJsonPath('data.2024-01-14.services.'.$relatedCity->id.'.0.id', $service->id);
        $response->assertJsonPath('data.2024-01-14.services.'.$city->id.'.0.participantText.P', '0 Beispiel');
        $response->assertJsonPath('data.2024-01-14.services.'.$city->id.'.0.cc_lesson', 'Barmherzigkeit');
        $response->assertJsonMissingPath('data.2024-01-14.services.'.$city->id.'.0.pastors');
    }

    public function test_month_exposes_self_assignment_capability(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id, ['permission' => 'r']);
        $user->assignRole(RoleService::ROLE_PREDICANT);
        $user->givePermissionTo(RoleService::PERMISSION_PREDICANT_SERVICES_CLAIM);
        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => Carbon::tomorrow(),
            'need_predicant' => true,
        ]);

        $serviceDate = $service->date;
        $this->assertNotNull($serviceDate);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.month', ['date' => $serviceDate->format('Y-m')]))
            ->assertOk();

        $path = 'data.'.$serviceDate->format('Y-m-d').'.services.'.$city->id.'.0';
        $response->assertJsonPath($path.'.canSelfAssign', true);
        $response->assertJsonPath($path.'.selfAssignViaPredicantClaim', true);

        $service->update(['need_predicant' => false]);
        $this->getJson(route('api.calendar.service', $service))
            ->assertJsonPath('data.canSelfAssign', false)
            ->assertJsonPath('data.selfAssignViaPredicantClaim', false);
    }

    /**
     * @return void
     */
    public function test_month_requires_auth()
    {
        $response = $this->getJson(route('api.calendar.month', ['date' => '2024-01']));
        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_service_requires_auth()
    {
        $service = Service::factory()->create();

        $response = $this->getJson(route('api.calendar.service', $service));
        $response->assertUnauthorized();
    }

    public function test_service_is_not_available_for_an_invisible_city(): void
    {
        $visibleCity = City::factory()->create();
        $hiddenCity = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($visibleCity->id);
        $service = Service::factory()->create(['city_id' => $hiddenCity->id]);

        $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.service', $service))
            ->assertNotFound();
    }

    /**
     * Keep a zero title even when it is the participant's only name component.
     */
    public function test_service_can_return_the_compact_calendar_representation(): void
    {
        $city = City::factory()->create();
        $user = User::factory()->create(['title' => '0', 'first_name' => null, 'last_name' => null]);
        $user->cities()->attach($city->id);
        $service = Service::factory()->create(['city_id' => $city->id]);
        $service->participants()->attach($user->id, ['category' => 'P']);

        $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.service', ['service' => $service, 'compact' => 1]))
            ->assertOk()
            ->assertJsonPath('data.id', $service->id)
            ->assertJsonPath('data.city_id', $city->id)
            ->assertJsonPath('data.participantText.P', '0');
    }

    /**
     * @return void
     */
    public function test_quick_pick_returns_services()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.quick-pick', ['date' => '01.01.2024']));

        $response->assertOk();
    }

    /**
     * @return void
     */
    public function test_quick_pick_requires_auth()
    {
        $response = $this->getJson(route('api.calendar.quick-pick', ['date' => '01.01.2024']));

        $response->assertUnauthorized();
    }

    /**
     * @return void
     */
    public function test_build_month_payload_contains_embedded_calendar_data()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id);
        Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2024-01-21 09:30:00',
        ]);

        /** @var array{loadedDate: string, data: array<string, array{services: array<int, mixed>}>} $payload */
        $payload = CalendarService::buildMonthPayload(Carbon::parse('2024-01-01 00:00:00'), $user);

        $this->assertSame('2024-01', $payload['loadedDate']);
        $this->assertArrayHasKey('2024-01-21', $payload['data']);
        $this->assertArrayHasKey($city->id, $payload['data']['2024-01-21']['services']);
    }

    /**
     * @return void
     */
    public function test_month_only_returns_service_events()
    {
        $city = City::factory()->create();
        $user = User::factory()->create();
        $user->cities()->attach($city->id);

        $service = Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2024-01-14 10:00:00',
            'event_class' => 'service',
            'title' => 'Gottesdienst',
        ]);

        Service::factory()->create([
            'city_id' => $city->id,
            'date' => '2024-01-15 19:00:00',
            'event_class' => 'event',
            'title' => 'Konzert',
        ]);

        $response = $this->actingAs($user, 'api')
            ->getJson(route('api.calendar.month', ['date' => '2024-01']));

        $response->assertOk();
        $response->assertJsonPath('data.2024-01-14.services.'.$city->id.'.0.id', $service->id);
        $response->assertJsonMissingPath('data.2024-01-15.services.'.$city->id.'.0');
    }
}
