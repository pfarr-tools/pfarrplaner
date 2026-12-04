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

use App\Support\UploadFileValidator;
use Tests\TestCase;
use ZipArchive;

/**
 * Prüft Endungs-, MIME- und Inhaltsregeln der Anhang-Uploads.
 */
class UploadFileValidatorTest extends TestCase
{
    /**
     * Erzeugt ein im Speicher gehaltenes ZIP-Archiv mit den angegebenen Dateien.
     *
     * @param  array<string, string>  $files  Dateiname => Inhalt.
     * @return string Vollständiger Inhalt des Archivs.
     */
    private function zipContent(array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-validator-test-');
        self::assertIsString($path);
        try {
            $archive = new ZipArchive;
            self::assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            foreach ($files as $name => $content) {
                self::assertTrue($archive->addFromString($name, $content));
            }
            $archive->close();
            $content = file_get_contents($path);
            self::assertIsString($content);

            return $content;
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Eine erlaubte Endung mit passendem MIME-Typ und Inhalt wird akzeptiert. */
    public function test_matching_pdf_upload_is_accepted(): void
    {
        $validator = new UploadFileValidator;
        $content = "%PDF-1.7\n1 0 obj\n<<>>\nendobj\n%%EOF\n";

        self::assertNull($validator->filenameError('gottesdienst.pdf', 'application/pdf'));
        self::assertNull($validator->contentError('gottesdienst.pdf', $content));
    }

    /** Unbekannte und ausführbare Endungen werden abgelehnt. */
    public function test_unknown_and_executable_extensions_are_rejected(): void
    {
        $validator = new UploadFileValidator;

        self::assertNotNull($validator->filenameError('installer.exe', 'application/octet-stream'));
        self::assertNotNull($validator->filenameError('skript.php', 'text/plain'));
        self::assertNotNull($validator->filenameError('bild.jpg', 'application/pdf'));
        self::assertNotNull($validator->filenameError('../bild.jpg', 'image/jpeg'));
    }

    /** Gefährliche Doppelendungen werden unabhängig von der letzten Endung abgelehnt. */
    public function test_dangerous_double_extensions_are_rejected(): void
    {
        $validator = new UploadFileValidator;

        self::assertStringContainsString(
            'Doppelendung',
            (string) $validator->filenameError('gottesdienst.php.jpg', 'image/jpeg')
        );
        self::assertStringContainsString(
            'Doppelendung',
            (string) $validator->filenameError('bild.jpg.exe', 'application/octet-stream')
        );
    }

    /** Der Dateiinhalt muss zur Endung passen, auch wenn der MIME-Typ stimmt. */
    public function test_content_must_match_extension(): void
    {
        $validator = new UploadFileValidator;

        self::assertStringContainsString(
            'Endung',
            (string) $validator->contentError('bild.jpg', 'Dies ist kein JPEG.')
        );
        self::assertNull($validator->contentError('notiz.txt', 'Gottesdienst am Sonntag.'));
    }

    /** Aktive Inhalte in einer Textdatei werden abgelehnt. */
    public function test_active_content_in_text_file_is_rejected(): void
    {
        $validator = new UploadFileValidator;

        self::assertNotNull($validator->contentError('notiz.txt', "<?php echo 'x';"));
        self::assertNotNull($validator->contentError('notiz.txt', '<script>alert(1)</script>'));
    }

    /** Ein gültiges ZIP wird akzeptiert, ein Pflichtbestandteil fehlt bei DOCX nicht unbemerkt. */
    public function test_zip_packages_are_checked_for_structure(): void
    {
        $validator = new UploadFileValidator;

        self::assertNull($validator->contentError('archiv.zip', $this->zipContent(['notiz.txt' => 'Termin'])));
        self::assertNotNull($validator->contentError('dokument.docx', $this->zipContent(['notiz.txt' => 'Termin'])));
        self::assertNull($validator->contentError(
            'dokument.docx',
            $this->zipContent(['word/document.xml' => '<document/>'])
        ));
    }

    /** Zip-Bombs werden anhand der entpackten Größe und der Dateianzahl begrenzt. */
    public function test_zip_bombs_are_rejected(): void
    {
        $validator = new UploadFileValidator(maxUncompressed: 100, maxFiles: 2, maxRatio: 0);
        $oversized = $this->zipContent(['gross.txt' => str_repeat('A', 5000)]);
        $tooManyFiles = $this->zipContent([
            'eins.txt' => 'a',
            'zwei.txt' => 'b',
            'drei.txt' => 'c',
        ]);

        self::assertStringContainsString('zu groß', (string) $validator->contentError('archiv.zip', $oversized));
        self::assertStringContainsString('zu viele', (string) $validator->contentError('archiv.zip', $tooManyFiles));
    }
}
