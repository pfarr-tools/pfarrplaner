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

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Liest Predigtmeditationen aus Württemberg von fachstelle-gottesdienst.de.
 *
 * Der Titel des Kalendertags wird in einen URL-Slug übersetzt; die gefundenen Links werden
 * im Cache zwischengespeichert und bei späteren Anfragen daraus gelesen.
 */
class PMWueStudyHelper extends AbstractStudyHelper
{
    /** @var string */
    public $title = 'Predigtmeditation aus Württemberg';

    /**
     * Liest die Predigtlinks der Predigtmeditationen aus Württemberg.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, string>>
     */
    public function read(array $data): array
    {
        return [];
    }

    /**
     * Ergänzt die Predigtlinks für das angeforderte Datum.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function getLinks(array $data): array
    {
        $myRecords = $this->getPMWueLinks($this->getDaySlug($data));
        /** @var array<string, string> $links Bereits vorhandene Links. */
        $links = $data['links'] ?? [];
        $data['links'] = array_merge($links, $myRecords);

        return $data;
    }

    /**
     * Ermittelt den URL-Slug aus dem Titel des angeforderten Tages.
     *
     * @param  array<string, mixed>  $data
     */
    protected function getDaySlug(array $data): string
    {
        if (! isset($data['title'])) {
            return '';
        }
        /** @var string $title Titel des angeforderten Tages. */
        $title = $data['title'];
        $title = Str::contains($title, '(') ? trim(Str::before($title, '(')) : trim($title);
        $title = Str::replace('So.', 'Sonntag', $title);
        $title = Str::replace('. Advent', '. Sonntag im Advent', $title);

        return Str::slug($title);
    }

    /**
     * Liest die Predigtlinks für den angegebenen Slug aus dem Cache oder der Website.
     *
     * @return array<string, string>
     */
    protected function getPMWueLinks(string $slug): array
    {
        if (Cache::has('pmwue-'.$slug)) {
            /** @var array<string, string> $cached */
            $cached = Cache::get('pmwue-'.$slug);

            return $cached;
        } else {
            if ('' == ($content = $this->getContent('https://www.fachstelle-gottesdienst.de/predigt/predigtmeditationen-aus-wuerttemberg/'.$slug))) {
                return [];
            }
            $links = [];

            $doc = new \DOMDocument;
            $doc->loadHTML(
                mb_convert_encoding(
                    Str::between($content, '<!--TYPO3SEARCH_begin-->', '<!--TYPO3SEARCH_end-->'),
                    'ISO-8859-1',
                    'UTF-8'
                )
            );
            $finder = new \DomXPath($doc);
            $sections = $finder->query("//*[contains(concat(' ', normalize-space(@class), ' '), ' section ')]");
            $sectionIdx = 0;
            if ($sections !== false) {
                /** @var \DOMElement $section */
                foreach ($sections as $section) {
                    if ($sectionIdx > 0) {
                        $sectionTitle = '';
                        foreach ($section->getElementsByTagName('h2') as $h2) {
                            $sectionTitle = trim((string) $h2->nodeValue);
                        }
                        foreach ($section->getElementsByTagName('a') as $link) {
                            $url = $link->getAttribute('href');
                            if (! Str::startsWith($url, 'http')) {
                                $url = 'https://www.fachstelle-gottesdienst.de/'.$url;
                            }
                            $links['['.$sectionTitle.'] '.trim((string) $link->nodeValue)] = $url;
                        }
                    }
                    $sectionIdx++;
                }
            }
            Cache::put('pmwue-'.$slug, $links);

            return $links;
        }
    }
}
