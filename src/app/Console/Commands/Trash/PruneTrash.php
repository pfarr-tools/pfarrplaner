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

namespace App\Console\Commands\Trash;

use App\Models\Leave\Absence;
use App\Models\Rites\Baptism;
use App\Models\Rites\Funeral;
use App\Models\Rites\Wedding;
use App\Models\Service;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/** Command zum Bereinigen des Papierkorbs. */
class PruneTrash extends Command
{
    /**
     * @var string
     */
    protected $signature = 'trash:prune {--days=30}';

    /**
     * @var string
     */
    protected $description = 'Permanently delete trash entries older than the retention period';

    /**
     * Löscht bereits als gelöscht markierte Datensätze nach Ablauf der Frist unwiderruflich.
     *
     * Die Frist wird über --days angegeben; für alle unterstützten Modelle
     * werden ältere Einträge ohne Soft-Delete-Scope gesucht und endgültig
     * entfernt. Der Vorgang wird pro Modell und insgesamt protokolliert.
     *
     * @return int Status 0 nach abgeschlossener Bereinigung.
     */
    public function handle(): int
    {
        $days = (int) $this->option('days');
        $cutoff = Carbon::now()->subDays($days);
        $pruned = 0;

        foreach ($this->supportedModels() as $label => $modelClass) {
            $records = $modelClass::query()
                ->withoutGlobalScope(SoftDeletingScope::class)
                ->whereNotNull('deleted_at')
                ->where('deleted_at', '<', $cutoff)
                ->get();

            /** @var Model $record */
            foreach ($records as $record) {
                $record->forceDelete();
                $pruned++;
            }

            if ($records->count() > 0) {
                $this->line($label.': '.$records->count().' Einträge endgültig gelöscht.');
            }
        }

        $this->info('Papierkorb bereinigt, insgesamt '.$pruned.' Einträge gelöscht.');

        return self::SUCCESS;
    }

    /**
     * @return array<string, class-string<Model>>
     */
    protected function supportedModels(): array
    {
        return [
            'Gottesdienste' => Service::class,
            'Abwesenheiten' => Absence::class,
            'Taufen' => Baptism::class,
            'Bestattungen' => Funeral::class,
            'Trauungen' => Wedding::class,
        ];
    }
}
