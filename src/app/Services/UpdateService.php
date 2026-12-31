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

namespace App\Services;

use Illuminate\Support\Env;

/**
 * Liefert die Commit-Kennung des ausgelieferten Quellstands.
 *
 * In Produktionsimages wird der Commit als unveränderliche Build-Metadaten
 * mitgeliefert. Nur in Entwicklungs- und Testumgebungen mit Git-Metadaten wird
 * ersatzweise `git rev-parse HEAD` ausgewertet.
 */
class UpdateService
{
    /**
     * Return current commit ID
     */
    public function currentCommit(): ?string
    {
        $configured = Env::get('PFARRPLANER_COMMIT');
        if (is_string($configured) && $configured !== '') {
            return trim($configured);
        }
        if (! is_dir(base_path('.git')) && ! is_dir(base_path('../.git'))) {
            return null;
        }
        $commit = shell_exec('git rev-parse HEAD 2>/dev/null');

        return is_string($commit) && trim($commit) !== '' ? trim($commit) : null;
    }
}
