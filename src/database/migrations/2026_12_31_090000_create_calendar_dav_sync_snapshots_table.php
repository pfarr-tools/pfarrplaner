<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt persistierte Objekt-Snapshots für inkrementelle CalDAV-Sync-Tokens.
     */
    public function up(): void
    {
        Schema::create('calendar_dav_sync_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->string('token', 128)->unique();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('calendar_connection_id')->constrained('calendar_connections')->cascadeOnDelete();
            $table->json('snapshot');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'calendar_connection_id']);
        });
    }

    /**
     * Entfernt die CalDAV-Snapshot-Tabelle.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_dav_sync_snapshots');
    }
};
