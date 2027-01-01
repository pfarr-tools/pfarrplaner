<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ergänzt materialisierte Vorkommen um eine stabile Serienidentität.
 *
 * Die Kennung entspricht der Recurrence-ID der Serie bzw. bei Zusatzterminen
 * der Ausnahme-ID. Dadurch behalten unveränderte Vorkommen bei einem Abgleich
 * ihre bestehenden Datensatz-IDs.
 */
class AddRecurrenceKeyToOccurencesTable extends Migration
{
    /**
     * Fügt die Spalte und den eindeutigen Serienschlüssel hinzu.
     */
    public function up(): void
    {
        Schema::table('occurences', function (Blueprint $table): void {
            $table->string('recurrence_key', 64)->nullable()->after('service_id');
            $table->unique(['service_id', 'recurrence_key'], 'occurences_service_recurrence_unique');
        });
    }

    /**
     * Entfernt den Serienschlüssel wieder.
     */
    public function down(): void
    {
        Schema::table('occurences', function (Blueprint $table): void {
            $table->dropUnique('occurences_service_recurrence_unique');
            $table->dropColumn('recurrence_key');
        });
    }
}
