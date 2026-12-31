<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Erstellt wiederverwendbare Kalenderdefinitionen und migriert bestehende Verbindungen.
     */
    public function up(): void
    {
        Schema::create('calendar_definitions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('slug', 191);
            $table->string('title');
            $table->string('color', 32)->nullable();
            $table->text('description')->nullable();
            $table->string('visibility', 32)->default('private');
            $table->json('filters');
            $table->timestamps();
            $table->unique(['owner_id', 'slug']);
        });

        Schema::table('calendar_connections', function (Blueprint $table): void {
            $table->foreignId('calendar_definition_id')
                ->nullable()
                ->after('user_id')
                ->constrained('calendar_definitions')
                ->nullOnDelete();
        });

        if (! Schema::hasTable('calendar_connections')) {
            return;
        }

        $connections = DB::table('calendar_connections')->orderBy('id')->get();
        foreach ($connections as $connection) {
            $cities = [];
            if (Schema::hasTable('calendar_connection_city')) {
                $rows = DB::table('calendar_connection_city')
                    ->where('calendar_connection_id', $connection->id)
                    ->orderBy('city_id')
                    ->get();
                foreach ($rows as $row) {
                    $rawCityId = $row->city_id ?? 0;
                    $rawType = $row->connection_type ?? 0;
                    $cities[] = [
                        'city_id' => is_scalar($rawCityId) ? (int) $rawCityId : 0,
                        'connection_type' => is_scalar($rawType) ? (int) $rawType : 0,
                    ];
                }
            }
            $filters = [
                'cities' => $cities,
                'include_hidden' => (bool) ($connection->include_hidden ?? false),
                'include_alternate' => (bool) ($connection->include_alternate ?? false),
                'include_vacations' => (bool) ($connection->include_vacations ?? false),
                'include_rite_anniversaries' => (bool) ($connection->include_rite_anniversaries ?? false),
            ];
            $rawTitle = $connection->title ?? '';
            $baseSlug = Str::slug(is_scalar($rawTitle) ? (string) $rawTitle : '');
            if ($baseSlug === '') {
                $baseSlug = 'kalender';
            }
            $slug = $baseSlug;
            $suffix = 2;
            while (DB::table('calendar_definitions')
                ->where('owner_id', $connection->user_id)
                ->where('slug', $slug)
                ->exists()) {
                $slug = $baseSlug.'-'.$suffix;
                $suffix++;
            }
            $definitionId = DB::table('calendar_definitions')->insertGetId([
                'uuid' => (string) Str::uuid(),
                'owner_id' => $connection->user_id,
                'slug' => $slug,
                'title' => is_scalar($connection->title ?? null) ? (string) $connection->title : $slug,
                'color' => null,
                'description' => null,
                'visibility' => 'private',
                'filters' => (string) json_encode($filters),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('calendar_connections')
                ->where('id', $connection->id)
                ->update(['calendar_definition_id' => $definitionId]);
        }
    }

    /**
     * Entfernt Verknüpfung und Kalenderdefinitionen.
     */
    public function down(): void
    {
        Schema::table('calendar_connections', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('calendar_definition_id');
        });
        Schema::dropIfExists('calendar_definitions');
    }
};
