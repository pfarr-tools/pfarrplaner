<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt das persistente Calendar Read Model samt Pivot-Beziehungen.
     */
    public function up(): void
    {
        Schema::create('calendar_entries', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('source_type', 64);
            $table->string('source_id', 191);
            $table->string('source_key', 191)->default('');
            $table->string('type', 64);
            $table->string('title', 500)->default('');
            $table->text('description')->nullable();
            $table->text('location')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->boolean('all_day')->default(false);
            $table->string('timezone', 64)->default('Europe/Berlin');
            $table->string('status', 32)->default('confirmed');
            $table->boolean('busy')->default(true);
            $table->string('visibility', 32)->default('private');
            $table->json('categories')->nullable();
            $table->json('metadata')->nullable();
            $table->string('series_uuid', 64)->nullable();
            $table->string('recurrence_id', 191)->nullable();
            $table->boolean('is_exception')->default(false);
            $table->string('content_hash', 64);
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['source_type', 'source_id', 'source_key']);
            $table->index(['starts_at', 'ends_at']);
            $table->index('type');
            $table->index('visibility');
            $table->index('series_uuid');
        });

        Schema::create('calendar_entry_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('calendar_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 64)->default('participant');
            $table->timestamps();
            $table->unique(['calendar_entry_id', 'user_id', 'role']);
        });

        Schema::create('calendar_entry_city', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('calendar_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('city_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['calendar_entry_id', 'city_id']);
        });

        Schema::create('calendar_entry_location', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('calendar_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['calendar_entry_id', 'location_id']);
        });

        Schema::create('calendar_entry_tag', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('calendar_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['calendar_entry_id', 'tag_id']);
        });
    }

    /**
     * Entfernt das Calendar Read Model.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_entry_tag');
        Schema::dropIfExists('calendar_entry_location');
        Schema::dropIfExists('calendar_entry_city');
        Schema::dropIfExists('calendar_entry_user');
        Schema::dropIfExists('calendar_entries');
    }
};
