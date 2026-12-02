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

use App\Liturgy\ItemHelpers\PsalmItemHelper;
use App\Models\Liturgy\Item;
use Illuminate\Support\Str;

/**
 * Erzeugt eine SNG-Datei für einen Psalm aus den Daten des liturgischen Elements.
 *
 * Die Verse werden mit Einrückung und Zeilenumbrüchen für SongBeamer aufbereitet.
 */
class Psalm extends AbstractSngFile
{
    /** @var Item */
    protected $item;

    protected $fileName = '';

    /** @var PsalmItemHelper */
    protected $helper;

    /**
     * Initialisiert die Psalmdatei mit dem Titel aus den Psalm-Daten des Elements.
     *
     * @param  Item  $item  Liturgisches Element mit Psalmangaben
     */
    public function __construct(Item $item)
    {
        $this->item = $item;
        $this->helper = new PsalmItemHelper($item);
        parent::__construct($this->helper->getTitleText());
    }

    /**
     * Erzeugt den SNG-Text mit Headern und den versweise getrennten Psalmzeilen.
     *
     * @return string SNG-Text des Psalms
     */
    public function toText()
    {
        $psalmData = $this->item->data['psalm'] ?? null;
        $title = is_array($psalmData) && is_string($psalmData['title'] ?? null) ? $psalmData['title'] : '';
        $this->setHeaders([
            'LangCount' => 1,
            'Title' => $title,
            'ChurchSongID' => $this->helper->getCodeText(),
            'Songbook' => $this->helper->getCodeText(),
            'CCLI' => '-',
            'Rights' => $this->helper->getTitleText(),
        ]);

        $text = $this->headersToText();

        foreach ($this->helper->getVerses() as $verse) {
            $text .= $this->line('---');
            foreach ($verse as $line) {
                $indent = Str::startsWith($line, "\t") ? 4 : 0;
                $text .= mb_convert_encoding($this->wordWrap(str_replace("\t", '', $line), $indent), 'ISO-8859-1', 'UTF-8');
            }
        }

        return $text;

    }

    /**
     * Get the data for the song profile
     */
    public function toProfile(): array
    {
        $profile = parent::toProfile();
        $profile['Lang1Style'] = '?L';
        $profile['UseSongProfile'] = '@@True';

        return $profile;
    }

    /**
     * Gibt das liturgische Element zurück, aus dem der Psalm erzeugt wird.
     *
     * @return Item Zugehöriges Element
     */
    public function getItem(): Item
    {
        return $this->item;
    }

    /**
     * Setzt das liturgische Element, aus dem der Psalm erzeugt wird.
     *
     * @param  Item  $item  Neues Element mit Psalmangaben
     */
    public function setItem(Item $item): void
    {
        $this->item = $item;
    }

    /**
     * Bildet die Beschriftung aus Elementtitel und Psalm-Titel.
     *
     * @return string Beschriftung für den Ablaufplan
     */
    public function getCaption()
    {
        return $this->item->title.': '.$this->getTitle();
    }
}
