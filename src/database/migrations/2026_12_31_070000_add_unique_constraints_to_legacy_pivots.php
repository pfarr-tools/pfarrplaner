<?php

use App\Services\LegacyPivotConstraintService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sichert zentrale Legacy-Pivots durch Deduplizierung und Unique-Indizes.
     */
    public function up(): void
    {
        app(LegacyPivotConstraintService::class)->apply();
    }

    /**
     * Entfernt die ergänzten Unique-Indizes.
     */
    public function down(): void
    {
        foreach ([
            'city_user' => ['city_id', 'user_id'],
            'parish_user' => ['parish_id', 'user_id'],
            'pool_user' => ['pool_id', 'user_id'],
            'city_pool' => ['city_id', 'pool_id'],
            'calendar_connection_city' => ['calendar_connection_id', 'city_id'],
        ] as $table => $columns) {
            if (Schema::hasTable($table)) {
                Schema::table($table, static function (Blueprint $blueprint) use ($columns): void {
                    $blueprint->dropUnique($columns);
                });
            }
        }
    }
};
