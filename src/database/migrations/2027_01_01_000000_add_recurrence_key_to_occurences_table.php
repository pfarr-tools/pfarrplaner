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

use App\Calendar\Services\RecurrenceKeyBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ergänzt materialisierte Vorkommen um eine stabile Serienidentität.
 *
 * Die Kennung entspricht der Recurrence-ID der Serie bzw. bei Zusatzterminen
 * der Ausnahme-ID. Bestehende Vorkommen werden vor dem Setzen des eindeutigen
 * Index deterministisch nachgefüllt; nicht rekonstruierbare Altzeilen erhalten
 * eine eindeutige legacy-<id>-Kennung, ohne ihre Datensatz-ID zu verlieren.
 */
class AddRecurrenceKeyToOccurencesTable extends Migration
{
    /**
     * Fügt die Spalte hinzu, füllt Bestandszeilen nach und setzt den Unique-Index.
     */
    public function up(): void
    {
        Schema::table('occurences', function (Blueprint $table): void {
            $table->string('recurrence_key', 64)->nullable()->after('service_id');
        });
        app(RecurrenceKeyBackfillService::class)->backfill();
        Schema::table('occurences', function (Blueprint $table): void {
            $table->unique(['service_id', 'recurrence_key'], 'occurences_service_recurrence_unique');
        });
    }

    /**
     * Entfernt den Unique-Index und die Serienkennung wieder.
     */
    public function down(): void
    {
        Schema::table('occurences', function (Blueprint $table): void {
            $table->dropUnique('occurences_service_recurrence_unique');
            $table->dropColumn('recurrence_key');
        });
    }
}
