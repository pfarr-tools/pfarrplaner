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

namespace App\Actions\SeatingSection;

use App\Seating\RowBasedSeatingModel;
use App\Seating\SeatingModels;

/**
 * Normalisiert die Eingabewerte eines Sitzbereichs.
 *
 * Ein übermittelter Sitzplatzmodell-Titel wird in die zugehörige Klasse
 * übersetzt, ein rein schwarzer Farbwert als leere Farbe behandelt und ohne
 * Angabe das zeilenbasierte Sitzplatzmodell als Standard gesetzt.
 */
class NormalizesSeatingSectionData
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (isset($data['seating_model']) && is_string($data['seating_model']) && ($model = SeatingModels::byTitle($data['seating_model'])) !== null) {
            $data['seating_model'] = get_class($model);
        }

        if (($data['color'] ?? '') === 'rgb(0,0,0)') {
            $data['color'] = '';
        }

        $data['seating_model'] = $data['seating_model'] ?? RowBasedSeatingModel::class;

        return $data;
    }
}
