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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Liturgy\LiturgySheets;

use App\Models\Service;

/**
 * Erzeugt einen für Musiker:innen optimierten Ablaufplan im Format DIN A4 als PDF.
 *
 * Die Datenlieferung ist derzeit auf eine leere Empfängerliste reduziert.
 */
class OrganistLiturgySheet extends AbstractLiturgySheet
{
    protected $title = 'Ablaufplan für Musiker:innen (DIN A4)';

    protected $icon = 'fa fa-file-pdf';

    /**
     * Liefert die zusätzlichen Daten für den Musiker-Ablaufplan.
     *
     * Derzeit wird nur eine leere Empfängerliste zurückgegeben, bis die Vorlage wieder befüllt wird.
     *
     * @param  Service  $service  Gottesdienst, dessen Ablaufplan gerendert wird
     * @return array<string, mixed> Daten für die Druckvorlage
     */
    protected function getData(Service $service)
    {
        // temporary override:
        return ['recipients' => []];
    }
}
