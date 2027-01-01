<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt lokale Ferien-/Feiertagsdaten, Abdeckungsnachweis und dauerhafte Serienausnahmen.
     */
    public function up(): void
    {
        Schema::create('school_holiday_periods', function (Blueprint $table): void {
            $table->id();
            $table->string('state', 8);
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('source')->nullable();
            $table->timestamps();
            $table->index(['state', 'starts_on', 'ends_on']);
        });

        Schema::create('public_holidays', function (Blueprint $table): void {
            $table->id();
            $table->string('state', 8);
            $table->string('name');
            $table->date('date');
            $table->string('source')->nullable();
            $table->timestamps();
            $table->unique(['state', 'date', 'name']);
        });

        Schema::create('calendar_holiday_coverages', function (Blueprint $table): void {
            $table->id();
            $table->string('state', 8);
            $table->unsignedSmallInteger('year');
            $table->string('kind', 16);
            $table->string('source')->nullable();
            $table->timestamp('imported_at')->nullable();
            $table->timestamps();
            $table->unique(['state', 'year', 'kind']);
        });

        Schema::create('service_recurrence_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->dateTime('original_starts_at');
            $table->dateTime('original_ends_at')->nullable();
            $table->string('kind', 16);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->json('overrides')->nullable();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['service_id', 'original_starts_at'], 'service_recurrence_exceptions_idx');
        });

        Schema::table('services', function (Blueprint $table): void {
            $table->boolean('exclude_school_holidays')->default(false);
            $table->string('school_holiday_state', 8)->nullable();
            $table->boolean('exclude_public_holidays')->default(false);
        });
    }

    /**
     * Entfernt die neuen Spalten und Tabellen.
     */
    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn(['exclude_school_holidays', 'school_holiday_state', 'exclude_public_holidays']);
        });
        Schema::dropIfExists('service_recurrence_exceptions');
        Schema::dropIfExists('calendar_holiday_coverages');
        Schema::dropIfExists('public_holidays');
        Schema::dropIfExists('school_holiday_periods');
    }
};
