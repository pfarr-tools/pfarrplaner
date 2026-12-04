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

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Remove duplicate team-user links and enforce pair uniqueness. */
    public function up(): void
    {
        $duplicatePairs = DB::table('team_user')
            ->select('team_id', 'user_id')
            ->groupBy('team_id', 'user_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicatePairs as $pair) {
            $firstId = DB::table('team_user')
                ->where('team_id', $pair->team_id)
                ->where('user_id', $pair->user_id)
                ->min('id');

            DB::table('team_user')
                ->where('team_id', $pair->team_id)
                ->where('user_id', $pair->user_id)
                ->where('id', '!=', $firstId)
                ->delete();
        }

        Schema::table('team_user', function (Blueprint $table): void {
            $table->unique(['team_id', 'user_id']);
        });
    }

    /** Remove the pair uniqueness constraint. */
    public function down(): void
    {
        Schema::table('team_user', function (Blueprint $table): void {
            // MariaDB may use the composite unique index to support this foreign key.
            $table->index('team_id');
            $table->dropUnique('team_user_team_id_user_id_unique');
        });
    }
};
