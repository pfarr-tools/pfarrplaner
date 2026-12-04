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

/**
 * Word-Dokument für einen dreifach gefalteten Flyer im A4-Querformat.
 *
 * Die Seite wird in drei Spalten unterteilt und mit durchlaufendem Seitenumbruch versehen,
 * damit die Flyersegmente hintereinander auf einer Seite liegen.
 */
class FoldedFlyerWordDocument extends DefaultWordDocument
{
    /**
     * Legt das Querformat mit drei Spalten und durchlaufendem Umbruch fest.
     *
     * @param  array<string, mixed>  $config  Layout-Konfiguration; wird von dieser Variante nicht ausgewertet.
     */
    protected function configureLayout($config)
    {
        $this->section = $this->phpWord->addSection(
            [
                'orientation' => 'landscape',
                'pageSizeH' => Converter::cmToTwip(21),
                'pageSizeW' => Converter::cmToTwip(29.7),
                'marginTop' => Converter::cmToTwip(1.5),
                'marginBottom' => Converter::cmToTwip(1.5),
                'marginLeft' => Converter::cmToTwip(1.5),
                'marginRight' => Converter::cmToTwip(1.5),
                'colsNum' => 3,
                'breakType' => 'continuous',
            ]
        );
    }

    /**
     * @param  string  $style  Font style name.
     * @return array<string, mixed>|null
     */
    public function getFontStyle($style)
    {
        switch ($style) {
            case 'heading1':
                return [
                    'name' => 'Sarabun Light',
                    'size' => 20,
                    'bold' => false,
                    'italic' => false,
                    'color' => '951981',
                ];
            case 'heading2':
                return [
                    'name' => 'Sarabun Light',
                    'size' => 14,
                    'bold' => false,
                    'italic' => false,
                    'color' => '951981',
                ];
            case 'heading3':
                return [
                    'name' => 'Sarabun Light',
                    'size' => 12,
                    'bold' => false,
                    'italic' => false,
                    'color' => '951981',
                ];
            case 'heading4':
                return [
                    'name' => 'Sarabun Light',
                    'size' => 11,
                    'bold' => true,
                    'italic' => false,
                ];
        }

        return null;
    }
}
