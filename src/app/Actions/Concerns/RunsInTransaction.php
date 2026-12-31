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

namespace App\Actions\Concerns;

use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Führt die Schritte einer Aktion atomar in einer Datenbanktransaktion aus.
 */
trait RunsInTransaction
{
    /**
     * Führt einen Transaktionsrumpf aus und gibt dessen Ergebnis zurück.
     *
     * @template T
     *
     * @param-immediately-invoked-callable $callback Transaktionsrumpf.
     *
     * @param  Closure(): T  $callback  Callback, der innerhalb der Transaktion läuft.
     * @return T Rückgabewert des Callbacks.
     */
    protected function transaction(Closure $callback): mixed
    {
        return DB::transaction($callback);
    }
}
