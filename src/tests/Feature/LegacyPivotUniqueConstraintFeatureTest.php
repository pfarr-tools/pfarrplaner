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
use App\Services\LegacyPivotConstraintService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Prüft Deduplizierung und Unique-Constraints der Legacy-Pivots.
 */
class LegacyPivotUniqueConstraintFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_duplicate_rows_are_cleaned_and_kept_unique(): void
    {
        $user = User::factory()->createOne();
        $city = City::factory()->createOne();
        $now = now();
        Schema::table('city_user', static function (Blueprint $table): void {
            $table->dropUnique(['city_id', 'user_id']);
        });
        DB::table('city_user')->insert([
            ['city_id' => $city->id, 'user_id' => $user->id, 'permission' => 'r', 'sorting' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['city_id' => $city->id, 'user_id' => $user->id, 'permission' => 'w', 'sorting' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);
        self::assertSame(2, DB::table('city_user')->where('city_id', $city->id)->count());

        $removed = app(LegacyPivotConstraintService::class)->apply();
        self::assertSame(1, $removed['city_user']);
        self::assertSame(1, DB::table('city_user')->where('city_id', $city->id)->count());
        self::assertSame('r', DB::table('city_user')->where('city_id', $city->id)->value('permission'));

        $this->expectException(QueryException::class);
        DB::table('city_user')->insert([
            'city_id' => $city->id,
            'user_id' => $user->id,
            'permission' => 'a',
            'sorting' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
