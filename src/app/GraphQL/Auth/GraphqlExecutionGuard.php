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

namespace App\GraphQL\Auth;

use App\GraphQL\GraphqlError;

/**
 * Überwacht die maximale Ausführungszeit einer einzelnen GraphQL-Abfrage.
 */
final class GraphqlExecutionGuard
{
    /** @var int Startzeit in Nanosekunden. */
    private int $startedAt;

    /**
     * Erzeugt einen Guard mit optional vorgegebener Startzeit für Tests.
     */
    public function __construct(?int $startedAtNanoseconds = null)
    {
        $this->startedAt = $startedAtNanoseconds ?? (int) hrtime(true);
    }

    /**
     * Bricht die Abfrage ab, sobald die konfigurierte Zeitgrenze überschritten ist.
     */
    public function check(): void
    {
        $limit = config('graphql.limits.max_execution_seconds', 10);
        if (! is_numeric($limit)) {
            return;
        }
        $seconds = (float) $limit;
        if ($seconds <= 0) {
            return;
        }
        $elapsed = (hrtime(true) - $this->startedAt) / 1_000_000_000;
        if ($elapsed > $seconds) {
            throw GraphqlError::queryTimeout();
        }
    }
}
