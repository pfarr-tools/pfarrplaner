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

namespace App\Actions\Attachment;

use Illuminate\Support\Facades\Storage;

/**
 * HTTP-unabhängige Beschreibung eines hochzuladenden Anhangs.
 */
final readonly class AttachmentUpload
{
    /**
     * Erzeugt eine Upload-Beschreibung aus Quelldatei und Dateiendung.
     */
    public function __construct(
        private string $sourcePath,
        private string $extension,
    ) {}

    /**
     * Liefert die Dateiendung ohne führenden Punkt.
     */
    public function extension(): string
    {
        return $this->extension;
    }

    /**
     * Speichert die Datei unter dem angegebenen Namen im Zielverzeichnis.
     */
    public function storeAs(string $directory, string $name): ?string
    {
        $contents = file_get_contents($this->sourcePath);
        if ($contents === false) {
            return null;
        }
        $path = trim($directory, '/').'/'.$name;

        return Storage::put($path, $contents) ? $path : null;
    }
}
