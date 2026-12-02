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

namespace App\Actions\SeatingRow;

/**
 * Normalisiert die Eingabewerte einer Sitzreihe.
 *
 * Nummerierte Titel werden auf zwei Stellen aufgefüllt und fehlende Angaben zu
 * Aufteilung, Sitzplätzen und Abstand mit Standardwerten versehen. Leerzeichen
 * in der Aufteilung werden entfernt.
 */
class NormalizesSeatingRowData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (is_numeric($data['title'])) {
            $data['title'] = str_pad((string) $data['title'], 2, '0', STR_PAD_LEFT);
        }

        $data['divides_into'] = $data['divides_into'] ?? 1;
        $data['seats'] = $data['seats'] ?? 1;
        $data['spacing'] = $data['spacing'] ?? 0;
        $split = $data['split'] ?? '';
        $data['split'] = is_string($split) ? str_replace(' ', '', $split) : '';

        return $data;
    }
}
