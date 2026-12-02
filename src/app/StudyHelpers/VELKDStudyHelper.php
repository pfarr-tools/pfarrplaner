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

namespace App\StudyHelpers;

use Illuminate\Support\Str;

/**
 * Liest die aktuelle Lesepredigt der VELKD.
 *
 * Aus der Startseite wird das Datum der verlinkten PDF-Datei ermittelt und daraus ein
 * Link für den entsprechenden Kalendertag erzeugt.
 */
class VELKDStudyHelper extends AbstractStudyHelper
{
    public $title = 'VELKD Lesepredigt';

    /** @var array<string, array<string, string>> */
    protected $records = [];

    /**
     * @param  array<string, mixed>  $data  Study helper input data.
     *                                      * @return array<string, array<string, string>>
     */
    public function read(array $data): array
    {
        if ('' == ($content = $this->getContent('https://www.velkd.de/schwerpunkte/liturgie/lesepredigt'))) {
            return [];
        }
        $content = Str::replace("\n", '', (string) $content);

        // https://www.velkd.de/fileadmin/user_upload/VELKD/PDF/Lesepredigt/Lesepredigt-01-02-2026.pdf
        preg_match('/Lesepredigt-(\d\d\-\d\d\-\d\d\d\d)/', $content, $matches);
        if (! isset($matches[1])) {
            return $this->records;
        }

        $myDate = Str::replace('-', '.', $matches[1]);
        $this->records[$myDate] = ['[VELKD] Lesepredigt für den '.$myDate => 'https://www.velkd.de/fileadmin/user_upload/VELKD/PDF/Lesepredigt/Lesepredigt-'.$matches[1].'.pdf'];

        return $this->records;
    }

    /**
     * @param  array<string, mixed>  $data  Input data.
     *                                      * @return array<string, string>
     */
    public function getLinks(array $data): array
    {
        /** @var array<string, string> $links Bereits vorhandene Links. */
        $links = $data['links'] ?? [];
        /** @var string $date Angefragtes Datum. */
        $date = $data['date'];
        $data['links'] = array_merge($links, $this->records[$date] ?? []);

        return $data;
    }
}
