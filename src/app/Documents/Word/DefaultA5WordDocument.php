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

namespace App\Documents\Word;

use PhpOffice\PhpWord\Shared\Converter;
use PhpOffice\PhpWord\Style\Paper;

/**
 * Word-Dokument im Hochformat auf A5-Papier.
 *
 * Überschreibt das Seitenlayout der Basisklasse mit A5-Maßen und schmalen Rändern, damit
 * erzeugte Dokumente auf gefaltete A5-Broschüren passen.
 */
class DefaultA5WordDocument extends DefaultWordDocument
{
    /**
     * Legt das A5-Seitenlayout fest und ersetzt die Abschnittsdefinition der Basisklasse.
     *
     * @param  array<string, mixed>  $config  Layout-Konfiguration; wird von dieser Variante nicht ausgewertet.
     */
    protected function configureLayout($config)
    {
        $paper = new Paper;
        $paper->setSize('A5');

        $this->section = $this->phpWord->addSection(
            [
                'orientation' => 'portrait',
                'pageSizeH' => $paper->getHeight(),
                'pageSizeW' => $paper->getWidth(),
                'marginTop' => Converter::cmToTwip(0.75),
                'marginBottom' => Converter::cmToTwip(0.75),
                'marginLeft' => Converter::cmToTwip(2),
                'marginRight' => Converter::cmToTwip(0.8),
            ]
        );
    }
}
