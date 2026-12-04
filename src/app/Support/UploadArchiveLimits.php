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
 */

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Prüft ZIP-Archive vor dem Entpacken oder der inhaltlichen Verarbeitung.
 *
 * Die Prüfung liest nur das zentrale Verzeichnis des Archivs. Damit werden
 * entpackte Gesamtgröße, Dateianzahl, Kompressionsverhältnis und unsichere
 * Pfadnamen begrenzt, bevor Speicher und Laufzeit durch ein präpariertes
 * Archiv (Zip-Bom beziehungsweise Slide-Bom) erschöpft werden können.
 */
class UploadArchiveLimits
{
    /** @var int Standardgrenze für die entpackte Gesamtgröße in Bytes (256 MiB). */
    public const DEFAULT_MAX_UNCOMPRESSED = 268435456;

    /** @var int Standardgrenze für die Anzahl der Archiveinträge. */
    public const DEFAULT_MAX_FILES = 1000;

    /** @var int Standardgrenze für das Verhältnis von entpackter zu komprimierter Größe. */
    public const DEFAULT_MAX_RATIO = 1000;

    /** @var list<string> Endungen, die in keinem Archiv und keinem Upload vorkommen dürfen. */
    public const DANGEROUS_EXTENSIONS = [
        'bat', 'cgi', 'cmd', 'com', 'exe', 'htaccess', 'htm', 'html', 'inc',
        'jar', 'js', 'jse', 'jsp', 'mjs', 'php', 'php3', 'php4', 'php5', 'php7', 'php8',
        'phar', 'pht', 'phtml', 'pl', 'ps1', 'py', 'rb', 'sh', 'svg', 'vbe', 'vbs', 'xhtml',
    ];

    /**
     * Prüft ein Archiv auf der Festplatte gegen die übergebenen Grenzen.
     *
     * @param  string  $path  Pfad der ZIP-Datei.
     * @param  int  $maxUncompressed  Maximale Summe der entpackten Dateigrößen in Bytes.
     * @param  int  $maxFiles  Maximale Anzahl der Archiveinträge.
     * @param  int  $maxRatio  Maximales Verhältnis entpackt/komprimiert; 0 deaktiviert die Prüfung.
     *
     * @throws RuntimeException Wenn das Archiv nicht lesbar ist oder eine Grenze überschritten wird.
     */
    public static function assertFileWithinLimits(
        string $path,
        int $maxUncompressed = self::DEFAULT_MAX_UNCOMPRESSED,
        int $maxFiles = self::DEFAULT_MAX_FILES,
        int $maxRatio = self::DEFAULT_MAX_RATIO
    ): void {
        $archive = new ZipArchive;
        if ($archive->open($path) !== true) {
            throw new RuntimeException('Das Archiv konnte nicht als ZIP-Archiv geöffnet werden.');
        }

        try {
            self::assertEntryCount($archive->numFiles, $maxFiles);
            $uncompressed = 0;
            $compressed = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $stat = $archive->statIndex($index);
                if (! is_array($stat)) {
                    throw new RuntimeException('Ein Archiveintrag konnte nicht gelesen werden.');
                }
                $size = $stat['size'] ?? null;
                $packedSize = $stat['comp_size'] ?? null;
                if (! is_int($size) || ! is_int($packedSize)) {
                    throw new RuntimeException('Die Größe eines Archiveintrags ist ungültig.');
                }
                $uncompressed += $size;
                $compressed += $packedSize;
                self::assertUncompressedSize($uncompressed, $maxUncompressed);
                $name = $stat['name'] ?? null;
                self::assertEntryName(is_string($name) ? $name : '');
            }
            self::assertRatio($uncompressed, $compressed, $maxRatio);
        } finally {
            $archive->close();
        }
    }

    /**
     * Begrenzt die Anzahl der Archiveinträge.
     *
     * @param  int  $count  Anzahl der Einträge im zentralen Verzeichnis.
     * @param  int  $maxFiles  Erlaubte Höchstanzahl.
     *
     * @throws RuntimeException Wenn die Anzahl überschritten wird.
     */
    private static function assertEntryCount(int $count, int $maxFiles): void
    {
        if ($count > $maxFiles) {
            throw new RuntimeException('Das Archiv enthält zu viele Dateien.');
        }
    }

    /**
     * Begrenzt die Summe der entpackten Dateigrößen.
     *
     * @param  int  $uncompressed  Bisher sumierte entpackte Größe in Bytes.
     * @param  int  $maxUncompressed  Erlaubte Höchstgröße in Bytes.
     *
     * @throws RuntimeException Wenn die Größe überschritten wird.
     */
    private static function assertUncompressedSize(int $uncompressed, int $maxUncompressed): void
    {
        if ($uncompressed > $maxUncompressed) {
            throw new RuntimeException('Die entpackte Größe des Archivs ist zu groß.');
        }
    }

    /**
     * Begrenzt das Verhältnis von entpackter zu komprimierter Größe.
     *
     * @param  int  $uncompressed  Summe der entpackten Größen in Bytes.
     * @param  int  $compressed  Summe der komprimierten Größen in Bytes.
     * @param  int  $maxRatio  Erlaubtes Höchstverhältnis; 0 deaktiviert die Prüfung.
     *
     * @throws RuntimeException Wenn das Verhältnis überschritten wird.
     */
    private static function assertRatio(int $uncompressed, int $compressed, int $maxRatio): void
    {
        if ($maxRatio > 0 && $compressed > 0 && ($uncompressed / $compressed) > $maxRatio) {
            throw new RuntimeException('Das Archiv hat ein ungewöhnlich hohes Kompressionsverhältnis.');
        }
    }

    /**
     * Verhindert Pfadtraversal und ausführbare Dateien innerhalb eines Archivs.
     *
     * @param  string  $name  Pfad des Archiveintrags.
     *
     * @throws RuntimeException Wenn der Eintrag einen unsicheren Pfad oder eine gefährliche Endung hat.
     */
    private static function assertEntryName(string $name): void
    {
        $segments = preg_split('#[\\\\/]+#', $name);
        if ($name === '' || $segments === false || str_starts_with($name, '/')
            || preg_match('#^[A-Za-z]:[\\\\/]#', $name) === 1
            || in_array('..', $segments, true)) {
            throw new RuntimeException('Das Archiv enthält einen unsicheren Dateipfad.');
        }
        foreach (preg_split('/[.\s]+/', $name) ?: [] as $part) {
            if (in_array(strtolower($part), self::DANGEROUS_EXTENSIONS, true)) {
                throw new RuntimeException('Das Archiv enthält eine gefährliche Dateiendung.');
            }
        }
    }
}
