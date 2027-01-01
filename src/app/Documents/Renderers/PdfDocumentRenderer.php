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

namespace App\Documents\Renderers;

use App\Documents\Contracts\DocumentRenderer;
use App\Documents\PDF;
use Closure;
use RuntimeException;

/**
 * Spezialisierter Renderer für PDF-Dokumente über Browsershot bzw. Blade-Ansichten.
 */
class PdfDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den PDF-Renderer für eine Ansicht oder eine injizierte Renderfunktion.
     *
     * @param  string  $view  Blade-Ansicht für den PDF-Inhalt.
     * @param  string  $header  Optionaler HTML-Kopfzeilentext.
     * @param  string  $footer  Optionaler HTML-Fußzeilentext.
     * @param  Closure|null  $renderer  Optionale Renderfunktion für isolierte Tests.
     */
    public function __construct(
        private readonly string $view = '',
        private readonly string $header = '',
        private readonly string $footer = '',
        private readonly ?Closure $renderer = null,
    ) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'pdf';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'application/pdf';
    }

    /**
     * Rendert die Daten als PDF-Bytes.
     *
     * @param  array<string, mixed>  $data  Vom Provider gelieferte Daten.
     *
     * @throws RuntimeException Wenn die Renderfunktion keinen Binärinhalt liefert.
     */
    public function render(array $data): string
    {
        if ($this->renderer !== null) {
            $content = ($this->renderer)($data);
            if (! is_string($content)) {
                throw new RuntimeException('PDF-Renderfunktion lieferte keinen gültigen Inhalt.');
            }

            return $content;
        }
        if ($this->view === '') {
            throw new RuntimeException('PDF-Renderer benötigt eine Ansicht oder Renderfunktion.');
        }

        return PDF::fromView($this->view, $data, $this->header, $this->footer)->pdf();
    }
}
