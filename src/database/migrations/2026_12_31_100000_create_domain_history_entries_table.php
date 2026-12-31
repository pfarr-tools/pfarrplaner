<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt die unveränderliche fachliche Historie für Entscheidungen und Statuswechsel.
     */
    public function up(): void
    {
        Schema::create('domain_history_entries', function (Blueprint $table): void {
            $table->id();
            $table->string('subject_type', 64);
            $table->string('subject_id', 191);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision', 64);
            $table->string('previous_state', 64)->nullable();
            $table->string('new_state', 64)->nullable();
            $table->text('reason')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['subject_type', 'subject_id']);
            $table->index('occurred_at');
        });
    }

    /**
     * Entfernt die fachliche Historientabelle.
     */
    public function down(): void
    {
        Schema::dropIfExists('domain_history_entries');
    }
};
