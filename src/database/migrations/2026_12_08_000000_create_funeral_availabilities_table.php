<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt die abwesenheitsbezogene Beerdigungsverfügbarkeit.
     */
    public function up(): void
    {
        Schema::create('funeral_availabilities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('absence_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->boolean('morning_available')->default(true);
            $table->boolean('local_standard_available')->default(true);
            $table->boolean('afternoon_available')->default(true);
            $table->timestamps();
            $table->unique(['absence_id', 'date']);
            $table->index('date');
        });
    }

    /**
     * Entfernt die abwesenheitsbezogene Beerdigungsverfügbarkeit.
     */
    public function down(): void
    {
        Schema::dropIfExists('funeral_availabilities');
    }
};
