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

namespace App\Http\Controllers;

use App\Liturgy\Bible\BibleText;
use App\Liturgy\Bible\BibleVersionResolver;
use App\Liturgy\Bible\ReferenceParser;
use App\Models\People\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Controller für die Auflösung von Bibelstellen.
 *
 * Wandelt eine Bibelstellenangabe in Text einer Übersetzung um und liefert
 * neben dem Fließtext auch die normalisierte Referenz und Copyright-Hinweise
 * als JSON zurück.
 */
class BibleController extends Controller
{
    /**
     * Get a bible text from a reference
     *
     * @param  Request  $request  Aktuelle Anfrage mit optionalen Anzeigeoptionen.
     * @param  string  $reference  Reference
     * @param  string|null  $version  Optional: Translation to be used
     * @return JsonResponse
     */
    public function text(Request $request, string $reference, $version = null)
    {
        /** @var User|null $user */
        $user = Auth::user();
        $version = $version ?: BibleVersionResolver::forUser($user);
        $reference = str_replace('–', '-', $reference);
        /** @var array{originalReference: string, correctedReference: string, version: string, versionCopyrights: string, parsed: array<int, array<string, mixed>>} $ref */
        $ref = ReferenceParser::getInstance()->parse($reference);
        $text = '';
        /** @var array<int, array{text: array<int, array{verse: string, text: string}>}> $bibleText */
        $bibleText = (new BibleText($version))->get($ref);

        $showVerseNumbers = $request->input('showVerseNumbers', true);
        $showReference = $request->input('showReference', false);

        foreach ($bibleText as $range) {
            foreach ($range['text'] as $verse) {
                $text .= ((bool) $showVerseNumbers ? $verse['verse'].' ' : '').$verse['text'].' ';
            }
        }
        if ($text !== '' && (bool) $showReference) {
            $text .= ' ('.$reference.')';
        }

        return response()->json(['text' => $text, 'reference' => $ref]);
    }
}
