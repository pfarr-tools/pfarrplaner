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

namespace App\Liturgy\ItemHelpers;

/**
 * Bereitet Psalmangaben, Titel und versweise Textgruppen eines Elements für Exporte auf.
 *
 * Fehlende Psalmdaten führen zu leeren Rückgabewerten statt zu einer Ausnahme.
 */
class PsalmItemHelper extends AbstractItemHelper
{
    /**
     * Gibt den Psalmcode mit Referenz und gegebenenfalls alternativer EG-Nummer zurück.
     */
    public function getCodeText(): string
    {
        if (! isset($this->item->data['psalm'])) {
            return '';
        }
        /** @var array{code?: string, songbook_abbreviation?: string, reference?: string, alt_eg?: string|int} $psalm */
        $psalm = $this->item->data['psalm'];
        $codeText = $psalm['code'] ?? $psalm['songbook_abbreviation'] ?? '';
        $codeText .= ' '.($psalm['reference'] ?? '')
            .(isset($psalm['alt_eg']) ? ' (EG '.$psalm['alt_eg'].')' : '');

        return $codeText;
    }

    /**
     * Gibt den Titel des Psalms zurück.
     */
    public function getTitleText(): string
    {
        if (! isset($this->item->data['psalm'])) {
            return '';
        }

        /** @var array{name?: string} $psalm */
        $psalm = $this->item->data['psalm'];

        return $psalm['name'] ?? '';
    }

    /**
     * Gibt die Verse des Psalms als Gruppen von Zeilen zurück.
     *
     * @return list<list<string>> Durch Einrückung gruppierte Psalmzeilen
     */
    public function getVerses(): array
    {
        if (! isset($this->item->data['psalm'])) {
            return [];
        }
        /** @var array{text?: string} $psalm */
        $psalm = $this->item->data['psalm'];
        $verses = [];
        $verse = [];
        $indent = false;
        foreach (explode("\n", $psalm['text'] ?? '') as $line) {
            if ($indent && (substr($line, 0, 1) != "\t")) {
                $indent = false;
                $verses[] = $verse;
                $verse = [$line];
            } else {
                $verse[] = $line;
                $indent = (substr($line, 0, 1) == "\t");
            }
        }
        if (count($verse) > 0) {
            $verses[] = $verse;
        }

        return $verses;
    }

    /**
     * Gibt die letzten Verse des Psalms als Text zurück.
     *
     * @param  int  $number  Anzahl der abschließenden Verse
     */
    public function getFinalVerses(int $number = 2): string
    {
        $verses = $this->getVerses();
        $stop = min($number, count($verses));
        $text = '';
        for ($i = count($verses) - 1; $i >= count($verses) - $stop; $i--) {
            $thisVerse = '';
            foreach ($verses[$i] as $line) {
                $thisVerse .= $line.PHP_EOL;
            }
            $text = $thisVerse.$text;
        }

        return $text;
    }
}
