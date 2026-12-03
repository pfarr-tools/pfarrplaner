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

namespace Tests\Unit;

use App\Support\UploadArchiveLimits;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

/**
 * Prüft die Grenzen vor der Verarbeitung von ZIP-Archiven.
 */
class UploadArchiveLimitsTest extends TestCase
{
    /**
     * Erzeugt eine temporäre ZIP-Datei.
     *
     * @param  array<string, string>  $files  Dateiname => Inhalt.
     * @return string Pfad der ZIP-Datei.
     */
    private function writeArchive(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-limits-test-');
        self::assertIsString($path);
        $archive = new ZipArchive;
        self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $content) {
            self::assertTrue($archive->addFromString($name, $content));
        }
        $archive->close();

        return $path;
    }

    /** Ein Archiv innerhalb der Grenzen wird akzeptiert. */
    public function test_archive_within_limits_is_accepted(): void
    {
        $path = $this->writeArchive(['notiz.txt' => str_repeat('A', 1000)]);
        try {
            UploadArchiveLimits::assertFileWithinLimits($path, 5000, 10, 100);
            self::assertSame("PK\x03\x04", file_get_contents($path, false, null, 0, 4));
        } finally {
            unlink($path);
        }
    }

    /** Die entpackte Gesamtgröße wird vor dem Entpacken begrenzt. */
    public function test_excessive_uncompressed_size_is_rejected(): void
    {
        $path = $this->writeArchive(['gross.txt' => str_repeat('A', 20000)]);
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('zu groß');
            UploadArchiveLimits::assertFileWithinLimits($path, 1000, 10, 0);
        } finally {
            unlink($path);
        }
    }

    /** Eine sehr große Anzahl von Dateien wird vor dem Entpacken begrenzt. */
    public function test_excessive_file_count_is_rejected(): void
    {
        $files = [];
        for ($index = 0; $index < 12; $index++) {
            $files['datei-'.$index.'.txt'] = 'x';
        }
        $path = $this->writeArchive($files);
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('zu viele');
            UploadArchiveLimits::assertFileWithinLimits($path, 10000, 5, 0);
        } finally {
            unlink($path);
        }
    }

    /** Ein ungewöhnlich hohes Kompressionsverhältnis wird gemeldet. */
    public function test_excessive_compression_ratio_is_rejected(): void
    {
        $path = $this->writeArchive(['gross.txt' => str_repeat('A', 20000)]);
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Kompressionsverhältnis');
            UploadArchiveLimits::assertFileWithinLimits($path, 100000, 10, 5);
        } finally {
            unlink($path);
        }
    }

    /** Pfadtraversal und gefährliche Endungen in Archiven werden abgelehnt. */
    public function test_unsafe_entry_names_are_rejected(): void
    {
        $traversal = $this->writeArchive(['../ausserhalb.txt' => 'x']);
        $executable = $this->writeArchive(['skript.php.jpg' => 'x']);
        try {
            try {
                UploadArchiveLimits::assertFileWithinLimits($traversal, 1000, 10, 0);
                self::fail('Pfadtraversal wurde nicht erkannt.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('unsicheren Dateipfad', $exception->getMessage());
            }
            try {
                UploadArchiveLimits::assertFileWithinLimits($executable, 1000, 10, 0);
                self::fail('Gefährliche Endung wurde nicht erkannt.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('gefährliche Dateiendung', $exception->getMessage());
            }
        } finally {
            unlink($traversal);
            unlink($executable);
        }
    }

    /** Eine Datei ohne ZIP-Struktur wird nicht als Archiv behandelt. */
    public function test_non_zip_file_is_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-limits-test-');
        self::assertIsString($path);
        try {
            file_put_contents($path, 'kein archiv');
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('ZIP-Archiv');
            UploadArchiveLimits::assertFileWithinLimits($path);
        } finally {
            unlink($path);
        }
    }
}
