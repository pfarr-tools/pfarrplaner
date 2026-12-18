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

use App\Http\Requests\ServiceRequest;
use App\Models\People\User;
use App\Models\Service;
use App\Services\RoleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class ServiceRequestFeatureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(RoleService::ROLE_SUPER_ADMIN);
    }

    public function test_rules_method_returns_array(): void
    {
        $request = new ServiceRequest;
        $rules = $request->rules();
        $this->assertIsArray($rules);
        $this->assertArrayHasKey('time', $rules);
    }

    public function test_valid_time_format_passes(): void
    {
        $request = new ServiceRequest;
        $validator = Validator::make(['time' => '10:00'], $request->rules());
        $this->assertTrue($validator->passes());
    }

    public function test_invalid_time_format_fails(): void
    {
        $request = new ServiceRequest;
        $validator = Validator::make(['time' => '25:00'], $request->rules());
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('time', $validator->errors()->toArray());
    }

    public function test_valid_offering_type_passes(): void
    {
        $request = new ServiceRequest;
        $validator = Validator::make(['offering_type' => 'eO'], $request->rules());
        $this->assertTrue($validator->passes());
    }

    public function test_invalid_offering_type_fails(): void
    {
        $request = new ServiceRequest;
        $validator = Validator::make(['offering_type' => 'invalid'], $request->rules());
        $this->assertFalse($validator->passes());
    }

    public function test_update_with_valid_data_succeeds(): void
    {
        Service::factory()->create();
        $service = Service::first();
        $this->assertNotNull($service);
        $this->actingAs($this->user)
            ->patch(route('service.update', $service->slug), [
                'description' => 'Testgottesdienst',
            ])
            ->assertStatus(302);
    }

    public function test_city_writer_can_update_a_service_in_their_city(): void
    {
        $cityWriter = User::factory()->create();
        $cityWriter->givePermissionTo('gd-bearbeiten');
        $service = Service::factory()->create();
        $cityWriter->writableCities()->attach($service->city_id, ['permission' => 'w']);

        $this->actingAs($cityWriter)
            ->patch(route('service.update', $service->slug), [
                'description' => 'Geänderter Gottesdienst',
            ])
            ->assertRedirect();
    }
}
