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

use App\Calendar\Services\LegacyRecurrenceExceptionBackfillService;
use Illuminate\Database\Migrations\Migration;

/**
 * Überführt vor der Serienmigration manuell gelöschte Vorkommen in dauerhafte Absagen.
 *
 * Die Migration verändert ausschließlich die Tabelle
 * `service_recurrence_exceptions`, löscht keine fachlichen Daten und ist
 * idempotent wiederholbar. Vorwärtsgerichtete Datenmigrationen werden bei
 * einem Rückfall über das verifizierte Datenbankbackup wiederhergestellt.
 */
return new class extends Migration
{
    /**
     * Rekonstruiert soweit eindeutig mögliche manuelle Einzelausschlüsse.
     */
    public function up(): void
    {
        app(LegacyRecurrenceExceptionBackfillService::class)->backfill();
    }

    /**
     * Lehnt einen automatischen Rückroll ab, weil rekonstruierte Absagen nicht sicher von neuen Ausnahmen trennbar sind.
     */
    public function down(): void
    {
        throw new LogicException(
            'Rekonstruierte Serienausnahmen sind vorwärtsgerichtet und nicht rückwärts migrierbar; verwenden Sie das dokumentierte Datenbankbackup.'
        );
    }
};
