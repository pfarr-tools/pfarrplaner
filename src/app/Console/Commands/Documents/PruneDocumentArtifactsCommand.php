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

namespace App\Console\Commands\Documents;

use App\Services\DocumentArtifactService;
use Illuminate\Console\Command;

/**
 * Entfernt abgelaufene Dokumentartefakte inklusive gespeicherter Dateien.
 */
class PruneDocumentArtifactsCommand extends Command
{
    protected $signature = 'documents:prune {--days= : Abweichende Aufbewahrungstage}';

    protected $description = 'Bereinigt abgelaufene Dokumentartefakte';

    /**
     * Führt die Aufbewahrungsbereinigung aus.
     */
    public function handle(DocumentArtifactService $artifacts): int
    {
        $daysOption = $this->option('days');
        $deleted = is_numeric($daysOption)
            ? $artifacts->prune(max(0, (int) $daysOption))
            : $artifacts->pruneExpired();
        $this->info($deleted.' Dokumentartefakte entfernt.');

        return self::SUCCESS;
    }
}
