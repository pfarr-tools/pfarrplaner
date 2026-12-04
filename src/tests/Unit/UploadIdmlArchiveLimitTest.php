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

use App\FileFormats\IDML;
use Illuminate\Support\Facades\Config;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * Prüft, dass IDML-Pakete erst nach der Grenzprüfung entpackt werden.
 */
class UploadIdmlArchiveLimitTest extends TestCase
{
    /**
     * Erzeugt ein IDML-ähnliches Paket mit einer Pavillonmarkierung.
     *
     * @param  int  $payloadSize  Größe des Markierungsparts in Bytes.
     * @return string Pfad der erzeugten ZIP-Datei.
     */
    private function writeIdml(int $payloadSize): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-idml-test-');
        self::assertIsString($path);
        $archive = new ZipArchive;
        self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($archive->addFromString('designmap.xml', str_repeat('A', $payloadSize)));
        $archive->close();

        return $path;
    }

    /** Ein IDML-Paket innerhalb der Grenzen wird wie gewohnt entpackt. */
    public function test_idml_within_limits_is_extracted(): void
    {
        Config::set('attachments.archives.max_uncompressed_size', 10000);
        $path = $this->writeIdml(100);
        try {
            $idml = new IDML($path, 'ev3');
            self::assertFileExists($idml->tempPath('designmap.xml'));
        } finally {
            unlink($path);
        }
    }

    /** Ein zu großes IDML-Paket wird vor dem Entpacken abgelehnt. */
    public function test_oversized_idml_is_rejected_before_extraction(): void
    {
        Config::set('attachments.archives.max_uncompressed_size', 100);
        $path = $this->writeIdml(5000);
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('zu groß');
            new IDML($path, 'ev3');
        } finally {
            unlink($path);
        }
    }
}
