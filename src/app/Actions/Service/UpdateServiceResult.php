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

namespace App\Actions\Service;

use App\Models\Leave\Poolmaster;
use App\Models\People\User;
use App\Models\Service;

/**
 * Ergebnis einer HTTP-unabhängigen Gottesdienst-Aktualisierung.
 */
final readonly class UpdateServiceResult
{
    /**
     * @param  Service  $service  Aktualisierter Gottesdienst.
     * @param  bool  $changed  Ob fachliche Änderungen gespeichert wurden.
     * @param  User|null  $newPoolmasterUser  Neu zugewiesene Person für eine separate Benachrichtigung.
     * @param  Poolmaster|null  $poolmaster  Zugehöriger Poolmaster-Eintrag.
     * @param  bool  $assignmentConflict  Ob die Poolmaster-Verfügbarkeit nicht mehr gilt.
     */
    public function __construct(
        public Service $service,
        public bool $changed,
        public ?User $newPoolmasterUser = null,
        public ?Poolmaster $poolmaster = null,
        public bool $assignmentConflict = false,
    ) {}
}
