<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt das persistierte Publikationsmodell mit Status und Rücknahmedaten.
     */
    public function up(): void
    {
        Schema::create('publications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('source_type', 64);
            $table->string('source_id', 191);
            $table->string('channel', 64);
            $table->string('status', 16)->default('pending');
            $table->json('payload');
            $table->string('deduplication_key', 191)->nullable()->unique();
            $table->string('external_id')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('withdrawn_at')->nullable();
            $table->timestamps();
            $table->index(['source_type', 'source_id', 'channel']);
            $table->index(['status', 'published_at']);
        });
    }

    /**
     * Entfernt die Publikationstabelle.
     */
    public function down(): void
    {
        Schema::dropIfExists('publications');
    }
};
