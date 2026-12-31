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

namespace App\Calendar\Data;

/**
 * Zusammenfassung eines Projektions-, Prüf- oder Reparaturlaufs.
 */
final readonly class ProjectionResult
{
    public function __construct(
        public int $inserted = 0,
        public int $updated = 0,
        public int $deleted = 0,
        public int $unchanged = 0,
    ) {}

    /**
     * Fügt zwei Ergebnisse zusammen.
     */
    public function merge(self $other): self
    {
        return new self(
            $this->inserted + $other->inserted,
            $this->updated + $other->updated,
            $this->deleted + $other->deleted,
            $this->unchanged + $other->unchanged,
        );
    }

    /**
     * Prüft, ob Änderungen erforderlich sind oder vorgenommen wurden.
     */
    public function hasChanges(): bool
    {
        return $this->inserted + $this->updated + $this->deleted > 0;
    }

    /**
     * Gesamtzahl der Änderungen.
     */
    public function totalChanges(): int
    {
        return $this->inserted + $this->updated + $this->deleted;
    }
}
