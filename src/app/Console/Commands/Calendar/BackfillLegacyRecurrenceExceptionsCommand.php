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

namespace App\Console\Commands\Calendar;

use App\Calendar\Services\LegacyRecurrenceExceptionBackfillService;
use Illuminate\Console\Command;

/**
 * Rekonstruiert dauerhafte Absagen aus manuell gelöschten Altvorkommen.
 */
class BackfillLegacyRecurrenceExceptionsCommand extends Command
{
    protected $signature = 'calendar:recurrence:backfill-legacy {--dry-run : Kandidaten nur ermitteln und nichts speichern}';

    protected $description = 'Rekonstruiert dauerhafte Serienabsagen aus vor der Serienmigration gelöschten Vorkommen';

    /**
     * Führt die Rekonstruktion aus und meldet die Ergebniszahlen.
     */
    public function handle(LegacyRecurrenceExceptionBackfillService $backfill): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $summary = $backfill->backfill($dryRun);
        $label = $dryRun ? 'Trockenlauf' : 'Rekonstruktion';
        $this->info(sprintf(
            '%s: %d Absagen angelegt, %d geplant, %d bereits vorhanden, %d zurückgestellt, %d Dienste übersprungen.',
            $label,
            $summary['created'],
            $summary['planned'],
            $summary['existing'],
            $summary['deferred'],
            $summary['skipped_services'],
        ));

        return self::SUCCESS;
    }
}
