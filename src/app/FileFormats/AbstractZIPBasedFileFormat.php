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

use App\Tools\SafeXmlParser;
use Closure;
use DOMDocument;
use ZipArchive;

/**
 * @phpstan-consistent-constructor
 */
class AbstractZIPBasedFileFormat
{
    /** @var ZipArchive Output file stream */
    protected $zip = null;

    /**
     * @return void
     */
    public function __construct()
    {
        $this->zip = new ZipArchive;
    }

    /**
     * Patch an XML file in the ZIP archive
     *
     * @param  string  $path  Path to the XML file relative to the root of the ZIP archive
     * @param  Closure  $callback  This will be called with the DOMDocument object of the XML file
     * @return void
     */
    protected function patchXMLFile(string $path, Closure $callback)
    {
        $xml = $this->zip->getFromName($path);
        if (empty($xml)) {
            throw new \RuntimeException("Empty XML passed for file $path");
        }
        $doc = SafeXmlParser::loadString($xml);
        $doc->preserveWhiteSpace = false;
        $doc->formatOutput = true;
        $callback($doc);
        $patchedXml = (string) $doc->saveXML();

        if ($path === '[Content_Types].xml') {
            $this->repackWithContentTypesFirst($patchedXml);

            return;
        }

        if ($this->zip->locateName($path) !== false) {
            $this->zip->deleteName($path);
        }
        $this->zip->addFromString($path, $patchedXml);
    }

    /**
     * Rebuild the archive with the content types stream as its first entry.
     *
     * OPC requires [Content_Types].xml to be the first part of a package. Replacing a
     * ZIP entry deletes and re-adds it at the end, so all parts are copied into a
     * fresh archive with the content types first and their original order preserved.
     *
     * @param  string  $contentTypesXml  Patched content types XML.
     *
     * @throws \RuntimeException When the archive cannot be rebuilt or reopened.
     */
    private function repackWithContentTypesFirst(string $contentTypesXml): void
    {
        // Pending delete/add operations leave ZipArchive's index table stale.
        // Closing and reopening flushes them so every part can be read reliably.
        $this->zip->close();
        if ($this->zip->open($this->documentFilePath) !== true) {
            throw new \RuntimeException('Office-Paket konnte nicht gelesen werden.');
        }

        /** @var list<array{name: string, contents: string}> $entries */
        $entries = [];
        for ($index = 0; $index < $this->zip->numFiles; $index++) {
            $name = $this->zip->getNameIndex($index);
            if (! is_string($name) || $name === '') {
                continue;
            }
            $contents = $this->zip->getFromName($name);
            if (is_string($contents)) {
                $entries[] = ['name' => $name, 'contents' => $contents];
            }
        }
        $this->zip->close();

        $temporaryPath = tempnam(dirname($this->documentFilePath), 'office-repack-');
        if ($temporaryPath === false) {
            throw new \RuntimeException('Office-Paket konnte nicht neu gepackt werden.');
        }

        try {
            $repacked = new ZipArchive;
            if ($repacked->open($temporaryPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Office-Paket konnte nicht neu gepackt werden.');
            }
            $repacked->addFromString('[Content_Types].xml', $contentTypesXml);
            foreach ($entries as $entry) {
                if ($entry['name'] === '[Content_Types].xml') {
                    continue;
                }
                $repacked->addFromString($entry['name'], $entry['contents']);
            }
            $repacked->close();

            if (! rename($temporaryPath, $this->documentFilePath)) {
                throw new \RuntimeException('Office-Paket konnte nicht ersetzt werden.');
            }
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        /** @var bool $reopened */
        $reopened = $this->zip->open($this->documentFilePath);
        if (! $reopened) {
            throw new \RuntimeException('Office-Paket konnte nicht wieder geöffnet werden.');
        }
    }

    /** @var string Path to the document file */
    protected string $documentFilePath = '';

    /**
     * @param  string  $documentFilePath  Path to the document file
     * @return static
     */
    public static function fromFile(string $documentFilePath)
    {
        $instance = new static;
        $instance->setDocumentFilePath($documentFilePath);

        return $instance;
    }

    /**
     * Set the path to the PPTX file
     */
    public function setDocumentFilePath(string $documentFilePath): void
    {
        $this->documentFilePath = $documentFilePath;
    }

    /**
     * Create a file in the ZIP archive from a string, deleting old versions of the file if necessary
     */
    protected function zipWriteString(string $path, string $content): void
    {
        if ($this->zip->locateName($path) !== false) {
            $this->zip->deleteName($path);
        }
        $this->zip->addFromString($path, $content);
    }

    /**
     * Appends CDATA safely, splitting any occurrences of "]]>" into multiple CDATA sections.
     */
    protected function appendSafeCdata(DOMDocument $doc, \DOMNode $parent, string $text): void
    {
        // If there's no CDATA terminator inside, simple:
        if (strpos($text, ']]>') === false) {
            $parent->appendChild($doc->createCDATASection("\n".$text."\n"));

            return;
        }

        // Split to avoid illegal CDATA termination
        $parts = explode(']]>', $text);

        // Leading newline for nicer diffs / similar to LO output
        $parent->appendChild($doc->createTextNode("\n"));

        $lastIdx = count($parts) - 1;
        foreach ($parts as $i => $part) {
            if ($part !== '') {
                $parent->appendChild($doc->createCDATASection($part));
            }
            // Re-insert the literal "]]>" between CDATA sections (as text), except after last part
            if ($i !== $lastIdx) {
                $parent->appendChild($doc->createTextNode(']]>'));
            }
        }

        $parent->appendChild($doc->createTextNode("\n"));
    }
}
