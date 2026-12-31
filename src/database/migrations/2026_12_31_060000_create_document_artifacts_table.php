<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt unveränderliche Dokumentartefakte mit Prüfsumme und Snapshot.
     */
    public function up(): void
    {
        Schema::create('document_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('owner_type', 64)->nullable();
            $table->string('owner_id', 191)->nullable();
            $table->string('kind', 64);
            $table->string('mime_type', 128);
            $table->string('path', 500)->unique();
            $table->string('checksum', 64);
            $table->unsignedBigInteger('size');
            $table->json('snapshot')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id']);
            $table->index('checksum');
        });
    }

    /**
     * Entfernt die Artefakt-Tabelle.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_artifacts');
    }
};
