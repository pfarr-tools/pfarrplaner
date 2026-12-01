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

use App\Models\People\Team;
use App\Models\People\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Lifecycle exposed by the team-user uniqueness migration for regression tests. */
interface TeamUserUniqueMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}

/** Verify the team-user pivot's database-level uniqueness guarantee. */
final class TeamUserConstraintFeatureTest extends TestCase
{
    use RefreshDatabase;

    /** The database rejects a duplicate team-user association. */
    public function test_team_user_pair_must_be_unique(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->create();

        DB::table('team_user')->insert([
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);

        $this->expectException(QueryException::class);
        DB::table('team_user')->insert([
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);
    }

    /** The migration retains the first row and removes only identical duplicates. */
    public function test_migration_deduplicates_existing_team_user_pairs(): void
    {
        $team = Team::factory()->create();
        $user = User::factory()->create();
        /** @var TeamUserUniqueMigrationLifecycle $migration Migration under test. */
        $migration = require database_path('migrations/2026_12_01_010000_add_unique_constraint_to_team_user.php');
        $migration->down();

        $firstId = DB::table('team_user')->insertGetId([
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);
        DB::table('team_user')->insert([
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);

        $migration->up();

        $this->assertSame(1, DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->count());
        $this->assertSame($firstId, DB::table('team_user')
            ->where('team_id', $team->id)
            ->where('user_id', $user->id)
            ->value('id'));

        $this->expectException(QueryException::class);
        DB::table('team_user')->insert([
            'team_id' => $team->id,
            'user_id' => $user->id,
        ]);
    }
}
