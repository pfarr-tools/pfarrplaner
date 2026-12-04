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

use App\Models\Liturgy\Item;
use ErrorException;
use ZipArchive;

/**
 * Baut ein SongBeamer-Ablaufpaket mit Liedern, Textfolien, Psalmen und Fremddateien.
 *
 * Das Paket wird als temporäres ZIP-Archiv erzeugt und an den Browser übergeben.
 */
class ImportableSchedule
{
    /** @var Schedule */
    protected $schedule;

    /** @var AbstractFile[] */
    protected $files = [];

    /** @var string[] */
    protected $imports = [];

    /** @var ObjectFile */
    protected $profiles;

    /**
     * @return void
     */
    public function __construct()
    {
        $this->schedule = new Schedule;

        $this->profiles = new ObjectFile('SngProfilesCollection', 'TSngProfilesCollection', []);
        $this->profiles->setPathInZip('BGSngProfiles.cfg');

        $this->files[] = $this->schedule;
        $this->files[] = $this->profiles;
    }

    /**
     * Add a song
     *
     * @return void
     */
    public function addSongItem(Item $item)
    {
        $song = new Song($item);
        $this->schedule->addItem($song->toScheduleItem());
        $this->files[] = $song;
        $this->profiles->addItem($song->toProfile());
    }

    /**
     * Add a simple text slide to the schedule and its song profile
     *
     * @param  array<string, string|int>  $scheduleOptions  Additional schedule item options
     * @param  array<string, string|int>  $profileOptions  Additional song profile options
     * @param  array<string, string|int>  $headerOptions  Additional SNG header options
     * @param  bool  $showTitle  Whether the title is rendered as a header
     * @return void
     */
    public function addSimpleTextItem(string $title, string $text, array $scheduleOptions = [], array $profileOptions = [], array $headerOptions = [], bool $showTitle = true)
    {
        $simpleText = new SimpleText($title, $text, $scheduleOptions, $profileOptions, $headerOptions, $showTitle);
        $this->schedule->addItem($simpleText->toScheduleItem());
        $this->files[] = $simpleText;
        $this->profiles->addItem($simpleText->toProfile());
    }

    /**
     * Add a reference to an external file in the schedule
     *
     * @return void
     */
    public function addImport(string $title, string $file, bool $importFile = true)
    {
        if (! file_exists($file)) {
            return;
        }
        if ($importFile) {
            $this->imports[] = $file;
        }
        $this->schedule->addItem([
            'Caption' => mb_convert_encoding($title, 'ISO-8859-1', 'UTF-8'),
            'Color' => SongBeamer::LOGO_COLOR,
            'FileName' => 'imports://'.basename($file),
            'Props' => [],
        ]);
    }

    /**
     * Add a psalm
     *
     * @return void
     */
    public function addPsalmItem(Item $item)
    {
        $psalm = new Psalm($item);
        $this->schedule->addItem($psalm->toScheduleItem());
        $this->files[] = $psalm;
        $this->profiles->addItem($psalm->toProfile());
    }

    /**
     * Add a colored section title
     *
     * @param  string  $title  Caption of the section
     * @return void
     */
    public function addSectionTitle($title)
    {
        $this->schedule->addItem([
            'Caption' => mb_convert_encoding($title, 'ISO-8859-1', 'UTF-8'),
            'Color' => '@@clWhite',
            'BGColor' => SongBeamer::LOGO_COLOR,
            'Props' => [],
        ]);
    }

    /**
     * Add an item simply as a greyed-out note
     *
     * @param  Item|string  $item
     * @return void
     */
    public function addGeneralItem($item)
    {
        $title = is_string($item) ? $item : $item->title;
        $this->schedule->addItem([
            'Caption' => mb_convert_encoding($title, 'ISO-8859-1', 'UTF-8'),
            'Color' => '@@clGray',
            'Props' => [],
        ]);
    }

    /**
     * Add a scripture reading
     *
     * @return void
     */
    public function addReadingItem(Item $item)
    {
        $title = $item['title'] ?? '';
        $title = is_string($title) ? $title : '';
        $suffix = '';
        if (isset($item->data['reference'])) {
            $reference = $item->data['reference'];
            $suffix = ': '.str_replace('–', '-', is_string($reference) ? $reference : '');
        }
        $this->schedule->addItem([
            'Caption' => mb_convert_encoding($title.$suffix, 'ISO-8859-1', 'UTF-8'),
            'Color' => '@@clGray',
            'Props' => [],
        ]);
    }

    /**
     * Create temporary ZIP file and dump contents to browser before deleting it
     *
     * @return string|false Path to the temporary ZIP file, or false if it could not be created
     *
     * @throws ErrorException
     */
    public function toZip()
    {
        $zipPath = tempnam(sys_get_temp_dir(), 'pp_sb_');
        $zip = new ZipArchive;
        $res = $zip->open($zipPath, ZipArchive::CREATE);
        if ($res !== true) {
            throw new ErrorException('Could not create ZIP file at '.$zipPath);
        }

        // add static files
        $zip->addFile(base_path('assets/songbeamer/BGProfiles.cfg'), 'BGProfiles.cfg');

        // add song files
        /** @var AbstractFile $file */
        foreach ($this->files as $file) {
            $file->addToZipFile($zip);
        }

        // add imports
        foreach ($this->imports as $file) {
            $zip->addFile($file, 'Files/'.basename($file));
        }

        $zip->close();

        return $zipPath;
    }

    /**
     * Gibt den Ablaufplan zurück, in den alle Einträge eingetragen werden.
     *
     * @return Schedule Ablaufplan des Pakets
     */
    public function getSchedule(): Schedule
    {
        return $this->schedule;
    }

    /**
     * @param  Schedule  $schedule  Schedule to use.
     */
    public function setSchedule(Schedule $schedule): void
    {
        $this->schedule = $schedule;
    }

    /**
     * Get the files to be written to the ZIP archive
     *
     * @return AbstractFile[]
     */
    public function getFiles(): array
    {
        return $this->files;
    }

    /**
     * Set the files to be written to the ZIP archive
     *
     * @param  AbstractFile[]  $files  Files to write to the archive
     */
    public function setFiles(array $files): void
    {
        $this->files = $files;
    }

    /**
     * Get the paths of the files to be imported into the ZIP archive
     *
     * @return string[]
     */
    public function getImports(): array
    {
        return $this->imports;
    }

    /**
     * Set the paths of the files to be imported into the ZIP archive
     *
     * @param  string[]  $imports  Absolute paths of the imported files
     */
    public function setImports(array $imports): void
    {
        $this->imports = $imports;
    }
}
