<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Entfernt das veraltete Day-Modell samt day_id-Spalte und Pivottabelle.
     */
    public function up(): void
    {
        if (Schema::hasTable('services') && Schema::hasColumn('services', 'day_id')) {
            $hasForeign = false;
            foreach (Schema::getForeignKeys('services') as $foreignKey) {
                $columns = $foreignKey['columns'] ?? [];
                if (is_array($columns) && in_array('day_id', $columns, true)) {
                    $hasForeign = true;
                }
            }
            $indexNames = [];
            foreach (Schema::getIndexes('services') as $index) {
                $columns = $index['columns'] ?? [];
                $name = $index['name'] ?? null;
                if (is_array($columns) && in_array('day_id', $columns, true)
                    && is_string($name) && $name !== '') {
                    $indexNames[] = $name;
                }
            }
            Schema::table('services', function (Blueprint $table) use ($hasForeign, $indexNames): void {
                if ($hasForeign) {
                    $table->dropForeign(['day_id']);
                }
                foreach ($indexNames as $indexName) {
                    $table->dropIndex($indexName);
                }
                $table->dropColumn('day_id');
            });
        }
        Schema::dropIfExists('city_day');
        Schema::dropIfExists('days');
    }

    /**
     * Stellt die veralteten Strukturen für einen Notfall-Rollback wieder her.
     */
    public function down(): void
    {
        if (! Schema::hasTable('days')) {
            Schema::create('days', function (Blueprint $table): void {
                $table->increments('id');
                $table->date('date');
                $table->string('name');
                $table->mediumText('description');
                $table->integer('day_type')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('city_day')) {
            Schema::create('city_day', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('day_id');
                $table->integer('city_id');
                $table->timestamps();
            });
        }
        if (Schema::hasTable('services') && ! Schema::hasColumn('services', 'day_id')) {
            Schema::table('services', function (Blueprint $table): void {
                $table->unsignedInteger('day_id')->nullable()->index();
            });
        }
    }
};
