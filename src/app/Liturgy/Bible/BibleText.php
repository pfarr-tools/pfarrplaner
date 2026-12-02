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

namespace App\Liturgy\Bible;

/**
 * Liest eine konfigurierte Bibeltextdatei und liefert Verse einer geparsten Perikope als Abschnitte.
 *
 * Bereits ausgegebene Verse werden innerhalb eines Aufrufs von get() nicht erneut geliefert.
 */
class BibleText
{
    /** @var string */
    protected $version = '';

    /** @var string[] */
    protected $text = [];

    /** @var array<string, array<string, string>> */
    protected $renderedVerses = [];

    /**
     * @param  string  $version
     */
    public function __construct($version = 'LUT17')
    {
        $this->version = $version;
        /** @var array<string, string> $versions Konfigurierte Bibeltextdateien. */
        $versions = config('bible.versions');
        $textFile = $versions[$version] ?? null;
        if ($textFile === null || $textFile === '') {
            throw new \Exception('Bibeltextdatei für '.$version.' nicht gefunden.');
        }
        if (! file_exists($textFile)) {
            throw new \Exception('Bibeltextdatei für '.$version.' nicht gefunden.');
        }
        $contents = file_get_contents($textFile);
        if ($contents === false) {
            throw new \RuntimeException('Bibeltextdatei für '.$version.' konnte nicht gelesen werden.');
        }
        $this->text = explode("\n", $contents);
    }

    /**
     * @param  array{parsed: array<int, array<string, mixed>>}  $reference
     * @return list<array<string, mixed>>
     */
    public function get(array $reference): array
    {
        $result = [];
        $this->renderedVerses = [];
        foreach ($reference['parsed'] as $section) {
            /** @var array<int, array<string, string>> $range Bereichsangaben der Perikope. */
            $range = $section['range'];
            $section['text'] = $this->getSection($range);
            $result[] = $section;
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, string>>  $reference
     * @return array<string, array<string, string>>
     */
    public function getSection(array $reference): array
    {
        $copy = false;
        $output = [];
        foreach ($this->text as $line) {
            if ($this->matches($line, $reference[0])) {
                $copy = true;
            }
            if ($reference[1]['verse'] == '') {
                if ($copy && (! $this->matches($line, $reference[1]))) {
                    return $output;
                }
                if (($data = $this->parse($line)) !== null) {
                    if ($copy && (! isset($this->renderedVerses[$data['referenceKey']]))) {
                        $output[$data['referenceKey']] = $data;
                        $this->renderedVerses[$data['referenceKey']] = $data;
                    }
                }
            } else {
                if (($data = $this->parse($line)) !== null) {
                    if ($copy && (! isset($this->renderedVerses[$data['referenceKey']]))) {
                        $output[$data['referenceKey']] = $data;
                        $this->renderedVerses[$data['referenceKey']] = $data;
                    }
                    if ($this->matches($line, $reference[1])) {
                        return $output;
                    }
                }
            }
        }

        return $output;
    }

    /**
     * @return array<string, string>|null
     */
    protected function parse(string $line)
    {
        $tmp = explode(' ', $line);
        $book = $tmp[0];
        if (! isset($tmp[1])) {
            return null;
        }
        [$chapter, $verse] = explode(':', $tmp[1]);
        $slug = $book.' '.$chapter.':'.$verse;
        $bookTitle = ReferenceParser::getInstance()->getBookTitle($book);

        return [
            'book' => $book,
            'bookTitle' => $bookTitle,
            'referenceKey' => $bookTitle.'|'.$chapter.'|'.$verse,
            'referenceText' => $bookTitle.' '.$chapter.','.$verse,
            'chapter' => $chapter,
            'verse' => $verse,
            'text' => str_replace($slug.' ', '', $line),
            'slug' => $slug,
        ];
    }

    /**
     * @param  array<string, string>  $reference
     */
    protected function matches(string $line, array $reference): bool
    {
        $ref = $reference['book'].' '.$reference['chapter'].':'.$reference['verse'];

        return strtolower(substr($line, 0, strlen($ref))) == strtolower($ref);
    }
}
