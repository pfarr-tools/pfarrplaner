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
use Closure;
use RuntimeException;

/**
 * Spezialisierter Renderer für iCalendar-Dateien (ICS).
 */
class IcsDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den ICS-Renderer mit optionaler Renderfunktion.
     *
     * @param  Closure|null  $renderer  Optionale Funktion, die aus Daten ICS-Bytes erzeugt.
     */
    public function __construct(private readonly ?Closure $renderer = null) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'ics';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'text/calendar';
    }

    /**
     * Rendert die Daten als iCalendar-Inhalt.
     *
     * @param  array<string, mixed>  $data  Dokumentdaten mit `ics` oder `ical`.
     *
     * @throws RuntimeException Wenn kein gültiger ICS-Inhalt verfügbar ist.
     */
    public function render(array $data): string
    {
        if ($this->renderer !== null) {
            $content = ($this->renderer)($data);
            if (! is_string($content)) {
                throw new RuntimeException('ICS-Renderfunktion lieferte keinen gültigen Inhalt.');
            }

            return $content;
        }
        $content = $data['ics'] ?? $data['ical'] ?? null;
        if (! is_string($content) || $content === '') {
            throw new RuntimeException('ICS-Renderer benötigt einen iCalendar-Inhalt.');
        }

        return $content;
    }
}
