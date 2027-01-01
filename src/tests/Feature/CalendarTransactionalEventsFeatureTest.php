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

use App\Actions\Replacement\CreateReplacement;
use App\Actions\Service\UpdateService as UpdateServiceAction;
use App\Actions\Service\UpdateServiceData;
use App\Architecture\ModuleRegistry;
use App\Events\Models\Replacement\CreatedReplacement;
use App\Events\ServiceUpdated;
use App\Models\Leave\Absence;
use App\Models\Leave\Replacement;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Prüft Transaktionsgrenzen und Event-Zeitpunkte kalenderrelevanter Schreibpfade.
 */
class CalendarTransactionalEventsFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** @var City Gemeinde für Gottesdiensttests. */
    private City $city;

    /** @var User Berechtigter Benutzer. */
    private User $user;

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
        $this->city = City::factory()->createOne();
        $this->user = User::factory()->createOne();
        $this->user->givePermissionTo(['gd-bearbeiten', 'gd-allgemein-bearbeiten']);
        $this->user->writableCities()->attach($this->city->id);
    }

    public function test_replacement_event_is_dispatched_only_after_outer_commit(): void
    {
        Event::fake([CreatedReplacement::class]);
        $absence = Absence::factory()->createOne();
        $user = $absence->user;
        self::assertNotNull($user);

        DB::beginTransaction();
        /** @var CreateReplacement $action */
        $action = app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'create'));
        $action->create($user, $absence, [
            'absence_id' => $absence->id,
            'from' => now()->toDateString(),
            'to' => now()->addDay()->toDateString(),
            'users' => [],
        ]);
        Event::assertNotDispatched(CreatedReplacement::class);
        DB::commit();
        Event::assertDispatchedTimes(CreatedReplacement::class, 1);
    }

    public function test_replacement_creation_rolls_back_with_outer_transaction(): void
    {
        Event::fake([CreatedReplacement::class]);
        $absence = Absence::factory()->createOne();
        $user = $absence->user;
        self::assertNotNull($user);
        $before = Replacement::query()->count();

        DB::beginTransaction();
        /** @var CreateReplacement $action */
        $action = app(app(ModuleRegistry::class)->requireContractFor(Replacement::class, 'create'));
        $action->create($user, $absence, [
            'absence_id' => $absence->id,
            'from' => now()->toDateString(),
            'to' => now()->addDay()->toDateString(),
            'users' => [],
        ]);
        DB::rollBack();

        self::assertSame($before, Replacement::query()->count());
        Event::assertNotDispatched(CreatedReplacement::class);
    }

    public function test_service_update_rolls_back_on_validation_failure_without_event(): void
    {
        Event::fake([ServiceUpdated::class]);
        $service = Service::factory()->createOne(['city_id' => $this->city->id, 'description' => 'Vorher']);

        try {
            app(UpdateServiceAction::class)->update(
                $this->user,
                $service,
                UpdateServiceData::fromArray(
                    ['description' => 'Nachher'],
                    ['adConfigs' => ['invalid' => ['offset' => -5]]],
                ),
            );
            self::fail('Ungültige Werbekonfiguration wurde nicht abgelehnt.');
        } catch (ValidationException) {
            $fresh = $service->fresh();
            self::assertNotNull($fresh);
            self::assertSame('Vorher', $fresh->description);
            Event::assertNotDispatched(ServiceUpdated::class);
        }
    }
}
