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

namespace App\FileFormats;

use App\Support\UploadArchiveLimits;
use App\Tools\SafeXmlParser;
use Illuminate\Support\Str;
use PhpOffice\PhpWord\Exception\Exception;
use PhpOffice\PhpWord\Shared\ZipArchive;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SimpleXMLElement;
use SplFileInfo;

/**
 * Class IDML
 */
class IDML
{
    /**
     * @var string
     */
    protected $tempFolder = '';

    /**
     * @var string
     */
    protected $prefix = '';

    /**
     * Öffnet ein IDML-Paket und entpackt es nach vorheriger Grenzprüfung.
     *
     * @param  string  $fileName  Pfad zum IDML-Archiv.
     * @param  string  $prefix  Präfix für erzeugte Kennungen.
     *
     * @throws Exception Wenn das Paket nicht verarbeitet werden kann.
     * @throws \RuntimeException Wenn das Archiv eine konfigurierte Grenze überschreitet.
     */
    public function __construct($fileName, $prefix)
    {
        $this->tempFolder = $this->tempdir();
        /** @var int|null $configuredSize */
        $configuredSize = config('attachments.archives.max_uncompressed_size');
        /** @var int|null $configuredFiles */
        $configuredFiles = config('attachments.archives.max_files');
        /** @var int|null $configuredRatio */
        $configuredRatio = config('attachments.archives.max_compression_ratio');
        UploadArchiveLimits::assertFileWithinLimits(
            $fileName,
            $configuredSize ?? UploadArchiveLimits::DEFAULT_MAX_UNCOMPRESSED,
            $configuredFiles ?? UploadArchiveLimits::DEFAULT_MAX_FILES,
            $configuredRatio ?? UploadArchiveLimits::DEFAULT_MAX_RATIO
        );
        $zip = new ZipArchive;
        if ($zip->open($fileName)) {
            $zip->extractTo($this->tempFolder);
            $zip->close();
        }
        $this->prefix = $prefix;
    }

    /**
     * Legt einen temporären Ordner für das IDML-Paket an.
     *
     * @return string Pfad des temporären Ordners.
     *
     * @throws \RuntimeException Wenn der temporäre Ordner nicht angelegt werden kann.
     */
    protected function tempdir()
    {
        $tempfile = tempnam(sys_get_temp_dir(), 'IDML_unpacked_');
        // you might want to reconsider this line when using this snippet.
        // it "could" clash with an existing directory and this line will
        // try to delete the existing one. Handle with caution.
        if (file_exists($tempfile)) {
            unlink($tempfile);
        }
        mkdir($tempfile);
        if (! is_dir($tempfile)) {
            throw new \RuntimeException('Temporärer IDML-Ordner konnte nicht angelegt werden.');
        }

        return (string) $tempfile;
    }

    /**
     * @param  float  $mm  Millimeters.
     * @return float
     */
    public static function mmToPoint($mm)
    {
        return $mm * 2.845275590551;
    }

    /**
     * @param  float  $pt  Points.
     * @return float
     */
    public static function pointToMm($pt)
    {
        return $pt / 2.845275590551;
    }

    /**
     * @return never
     */
    public function build()
    {
        // Get real path for our folder
        $rootPath = realpath($this->tempFolder);
        if ($rootPath === false) {
            throw new \RuntimeException('Temporärer IDML-Ordner konnte nicht aufgelöst werden.');
        }
        $tempFile = tempnam(sys_get_temp_dir(), 'IDML_build_');

        // Initialize archive object
        $zip = new ZipArchive;
        $zip->open($tempFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        // Create recursive directory iterator
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($rootPath),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        $added = [];
        foreach ($files as $name => $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }
            // Skip directories (they would be added automatically)
            if (! $file->isDir()) {
                // Get real and relative path for current file
                $filePath = (string) $file->getRealPath();
                $relativePath = substr($filePath, strlen($rootPath) + 1);

                // Add current file to archive
                $added[] = [$filePath, $relativePath];
                $zip->addFile($filePath, $relativePath);
            }
        }

        // Zip archive will be created only after closing object
        $zip->close();

        // send to browser
        $this->forceDownload(
            $tempFile,
            'application/vnd.adobe.indesign-idml-package',
            'build-ev3_'.now()->format('YmdHis').'.idml'
        );
    }

    /**
     * Force the browser to download a file
     *
     * @param  string  $file  File to send.
     * @param  string  $mimeType  Content type of the download.
     * @param  string  $fileName  Download file name.
     * @return never
     */
    public function forceDownload($file, $mimeType = 'application/vnd.adobe.indesign-idml-package', $fileName = '')
    {
        if ($fileName == '') {
            $fileName = pathinfo($file, PATHINFO_BASENAME);
        }
        header('Content-Type: '.$mimeType);
        header('Content-Transfer-Encoding: Binary');
        header('Content-disposition: attachment; filename="'.$fileName.'"');
        if (! file_exists($file) && file_exists($this->tempPath($file))) {
            $file = $this->tempPath($file);
        }
        readfile($file);
        exit;
    }

    /**
     * Get the full path from a relative path in the temp folder
     *
     * @param  string  $file  Relative path.
     * @return string
     */
    public function tempPath($file)
    {
        return $this->tempFolder.'/'.$file;
    }

    /**
     * @param  string  $file  Relative path.
     * @return SimpleXMLElement|false
     */
    public function getXML($file)
    {
        $xml = file_get_contents($this->tempPath($file));
        if (! is_string($xml)) {
            return false;
        }

        try {
            return SafeXmlParser::loadSimpleXmlString($xml);
        } catch (\UnexpectedValueException) {
            return false;
        }
    }

    /**
     * @param  string  $file  Relative path.
     * @return void
     */
    public function setXML($file, SimpleXMLElement $xml)
    {
        $this->renderToFile($file, $xml->__toString());
    }

    /**
     * Write text to a file in the temp directory
     *
     * @param  string  $filePath  a relative path in the temp folder
     * @param  string  $code  contents
     * @return void
     */
    public function renderToFile($filePath, $code)
    {
        file_put_contents($this->tempPath($filePath), $code);
    }

    /**
     * Remove a file from the temp directory
     *
     * @param  string  $filePath  Relative path in the temp folder.
     * @return void
     */
    public function removeFile($filePath)
    {
        if (file_exists($this->tempPath($filePath))) {
            unlink($this->tempPath($filePath));
        }
    }

    /**
     * Get a unique identifier
     *
     * @param  string  $type  Identifier type.
     * @return string
     */
    public function getUID($type = '')
    {
        return $this->prefix.'_'.($type ?: '').'_'.Str::random(16);
    }

    /**
     * Delete temp folder upon garbage collection
     */
    public function __destruct()
    {
        $this->deleteFolder($this->tempFolder);
    }

    /**
     * Delete a folder from the disk
     *
     * @param  string  $dirname  Directory to remove.
     * @return bool
     */
    protected function deleteFolder($dirname)
    {
        $dir_handle = is_dir($dirname) ? opendir($dirname) : false;
        if ($dir_handle === false) {
            return false;
        }
        while ($file = readdir($dir_handle)) {
            if ($file != '.' && $file != '..') {
                if (! is_dir($dirname.'/'.$file)) {
                    unlink($dirname.'/'.$file);
                } else {
                    $this->deleteFolder($dirname.'/'.$file);
                }
            }
        }
        closedir($dir_handle);
        rmdir($dirname);

        return true;
    }

    /**
     * @return string
     */
    public function BR()
    {
        return chr(0xE2).chr(0x80).chr(0xA8);
    }
}
