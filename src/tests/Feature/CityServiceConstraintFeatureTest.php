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

use App\Models\Places\City;
use App\Models\Service;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Lifecycle exposed by the city-service uniqueness migration for regression tests. */
interface CityServiceUniqueMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}

/** Verify the city-service pivot's database-level uniqueness guarantee. */
final class CityServiceConstraintFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** The database rejects a duplicate city-service association. */
    public function test_city_service_pair_must_be_unique(): void
    {
        $service = Service::factory()->create();
        $city = City::factory()->create();

        DB::table('city_service')->insert([
            'city_id' => $city->id,
            'service_id' => $service->id,
        ]);

        $this->expectException(QueryException::class);
        DB::table('city_service')->insert([
            'city_id' => $city->id,
            'service_id' => $service->id,
        ]);
    }

    /** The migration retains the first row and removes only identical duplicates. */
    public function test_migration_deduplicates_existing_city_service_pairs(): void
    {
        $service = Service::factory()->create();
        $city = City::factory()->create();
        /** @var CityServiceUniqueMigrationLifecycle $migration Migration under test. */
        $migration = require database_path('migrations/2026_12_01_000000_add_unique_constraint_to_city_service.php');
        $migration->down();

        $firstId = DB::table('city_service')->insertGetId([
            'city_id' => $city->id,
            'service_id' => $service->id,
        ]);
        DB::table('city_service')->insert([
            'city_id' => $city->id,
            'service_id' => $service->id,
        ]);

        $migration->up();

        $this->assertSame(1, DB::table('city_service')
            ->where('city_id', $city->id)
            ->where('service_id', $service->id)
            ->count());
        $this->assertSame($firstId, DB::table('city_service')
            ->where('city_id', $city->id)
            ->where('service_id', $service->id)
            ->value('id'));

        $this->expectException(QueryException::class);
        DB::table('city_service')->insert([
            'city_id' => $city->id,
            'service_id' => $service->id,
        ]);
    }
}
