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
    /** Remove redundant city-service links and enforce pair uniqueness. */
    public function up(): void
    {
        $duplicatePairs = DB::table('city_service')
            ->select('city_id', 'service_id')
            ->groupBy('city_id', 'service_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicatePairs as $pair) {
            $firstId = DB::table('city_service')
                ->where('city_id', $pair->city_id)
                ->where('service_id', $pair->service_id)
                ->min('id');

            DB::table('city_service')
                ->where('city_id', $pair->city_id)
                ->where('service_id', $pair->service_id)
                ->where('id', '!=', $firstId)
                ->delete();
        }

        Schema::table('city_service', function (Blueprint $table): void {
            $table->unique(['city_id', 'service_id']);
        });
    }

    /** Remove the pair uniqueness constraint. */
    public function down(): void
    {
        Schema::table('city_service', function (Blueprint $table): void {
            $table->dropUnique('city_service_city_id_service_id_unique');
        });
    }
};
