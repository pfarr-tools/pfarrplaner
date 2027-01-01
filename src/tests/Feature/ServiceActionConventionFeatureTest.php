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

use App\Actions\Service\AssignServiceParticipants;
use App\Actions\Service\CreateService;
use App\Actions\Service\DeleteService;
use App\Events\ServiceBeforeDelete;
use App\Events\ServiceCreated;
use App\Models\Location;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Prüft HTTP-unabhängige Create-/Delete-/Teilnehmer-Aktionen für Gottesdienste.
 */
class ServiceActionConventionFeatureTest extends TestCase
{
    use RefreshDatabase;

    private City $city;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Storage::put('liturgy/.json', '{"Tage":[]}');
        Storage::put('liturgy/2027.json', '{"Tage":[]}');
        $this->app->make(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['gd-bearbeiten', 'gd-allgemein-bearbeiten'] as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
        }
        $this->city = City::factory()->createOne();
        $this->user = User::factory()->createOne();
        $this->user->givePermissionTo(['gd-bearbeiten', 'gd-allgemein-bearbeiten']);
        $this->user->cities()->attach($this->city->id, ['permission' => 'w']);
    }

    public function test_create_action_authorizes_sets_slug_and_dispatches_event(): void
    {
        Event::fake([ServiceCreated::class]);
        $location = Location::factory()->createOne(['city_id' => $this->city->id]);
        $service = app(CreateService::class)->create($this->user, [
            'city_id' => $this->city->id,
            'location_id' => $location->id,
            'date' => '2027-01-03 10:00:00',
            'time' => '10:00',
            'meeting_url' => '',
        ]);

        self::assertNotSame('', $service->slug);
        self::assertSame($this->city->id, $service->city_id);
        Event::assertDispatched(ServiceCreated::class);

        $this->expectException(AuthorizationException::class);
        app(CreateService::class)->create(User::factory()->createOne(), [
            'city_id' => $this->city->id,
        ]);
    }

    public function test_delete_action_is_authorized_and_dispatches_before_delete_event(): void
    {
        Event::fake([ServiceBeforeDelete::class]);
        $service = Service::factory()->createOne(['city_id' => $this->city->id]);

        app(DeleteService::class)->delete($this->user, $service);

        self::assertSoftDeleted('services', ['id' => $service->id]);
        Event::assertDispatched(ServiceBeforeDelete::class);

        $other = Service::factory()->createOne(['city_id' => City::factory()->createOne()->id]);
        $this->expectException(AuthorizationException::class);
        app(DeleteService::class)->delete($this->user, $other);
    }

    public function test_assign_action_toggles_and_replaces_participants(): void
    {
        $service = Service::factory()->createOne(['city_id' => $this->city->id]);
        $first = User::factory()->createOne();
        $second = User::factory()->createOne();
        $action = app(AssignServiceParticipants::class);

        $action->assign($this->user, $service, ['P'], [$first->id]);
        $fresh = $service->fresh();
        self::assertNotNull($fresh);
        self::assertTrue($fresh->pastors()->whereKey($first->id)->exists());

        $action->assign($this->user, $service, ['P'], [$first->id]);
        $fresh = $service->fresh();
        self::assertNotNull($fresh);
        self::assertFalse($fresh->pastors()->whereKey($first->id)->exists());

        $action->assign($this->user, $service, ['P'], [$first->id, $second->id], true, true);
        $fresh = $service->fresh();
        self::assertNotNull($fresh);
        self::assertTrue($fresh->pastors()->whereKey($second->id)->exists());
        self::assertTrue($fresh->pastors()->whereKey($first->id)->exists());

        $this->expectException(AuthorizationException::class);
        $action->assign(User::factory()->createOne(), $service, ['P'], [$first->id]);
    }
}
