<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt Append-only-Änderungshistorie und Sync-Token-Tabelle.
     */
    public function up(): void
    {
        Schema::create('calendar_entry_changes', function (Blueprint $table): void {
            $table->id();
            $table->string('entry_uuid', 64);
            $table->string('source_type', 64);
            $table->string('source_id', 191);
            $table->string('source_key', 191)->default('');
            $table->string('change_type', 16);
            $table->unsignedInteger('revision')->default(1);
            $table->json('changed_fields')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['entry_uuid', 'id']);
            $table->index(['source_type', 'source_id', 'source_key']);
            $table->index('occurred_at');
        });

        Schema::create('calendar_sync_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 128)->unique();
            $table->string('subject_type', 32);
            $table->string('subject_id', 191);
            $table->unsignedBigInteger('last_sequence')->default(0);
            $table->string('filter_hash', 64);
            $table->string('access_hash', 64);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    /**
     * Entfernt Änderungshistorie und Sync-Tokens.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_sync_tokens');
        Schema::dropIfExists('calendar_entry_changes');
    }
};
