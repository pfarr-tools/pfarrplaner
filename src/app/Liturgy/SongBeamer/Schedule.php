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

namespace App\Liturgy\SongBeamer;

/**
 * Repräsentiert die Datei Schedule.col mit den Einträgen des SongBeamer-Ablaufplans.
 *
 * Einträge werden als Konfigurationsblöcke in die Objektdatei geschrieben.
 */
class Schedule extends ObjectFile
{
    protected $pathInZip = 'Schedule.col';

    /**
     * Initialisiert den Ablaufplan mit den vorgegebenen Einträgen.
     *
     * @param  array<array-key, array<string, mixed>|string>  $items  Vorgegebene Ablaufeinträge
     */
    public function __construct($items = [])
    {
        parent::__construct('AblaufPlanItems', 'TAblaufPlanItems', $items);
    }

    /**
     * Gibt den festen Pfad der Ablaufdatei im ZIP-Archiv zurück.
     *
     * @return string Archivpfad Schedule.col
     */
    public function getPathInZip(): string
    {
        return $this->pathInZip;
    }

    /**
     * Setzt den Pfad der Ablaufdatei im ZIP-Archiv.
     *
     * @param  string  $pathInZip  Neuer Archivpfad
     */
    public function setPathInZip(string $pathInZip): void
    {
        $this->pathInZip = $pathInZip;
    }
}
