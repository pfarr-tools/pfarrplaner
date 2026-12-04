<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Legt die Tabelle sessions für serverseitige Sitzungen an.
     *
     * Gespeichert werden Sitzungskennung, optionaler Benutzer, IP-Adresse, User-Agent, Sitzungsinhalt und letzte Aktivität; die Indizes beschleunigen Sitzungs- und Benutzerabfragen.
     */
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Entfernt die Sitzungstabelle und damit alle gespeicherten Sitzungen.
     */
    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
