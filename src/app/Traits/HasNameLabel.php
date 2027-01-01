<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Traits;

/**
 * Liefert die Anzeigebezeichnung eines Modells aus seinem Namen.
 *
 * Modelle verwenden diesen Trait ausdrücklich, wenn ihr `label`-Accessor den
 * Wert des Attributs `name` widerspiegeln soll.
 */
trait HasNameLabel
{
    /**
     * Liefert den Namen des Modells als Anzeigebezeichnung.
     *
     * @return string Name oder leere Zeichenkette, wenn kein skalares Namensattribut gesetzt ist.
     */
    public function getLabelAttribute(): string
    {
        $name = $this->name ?? '';

        return is_scalar($name) ? (string) $name : '';
    }
}
