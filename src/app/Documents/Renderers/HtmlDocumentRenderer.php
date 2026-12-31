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

/**
 * Einfacher HTML-Renderer für Dokument-Snapshots.
 */
class HtmlDocumentRenderer implements DocumentRenderer
{
    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return 'html';
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return 'text/html';
    }

    /**
     * Rendert Titel und Inhalt als minimales HTML-Dokument.
     *
     * @param  array<string, mixed>  $data  Dokumentdaten mit `title` und `body`.
     */
    public function render(array $data): string
    {
        $title = is_scalar($data['title'] ?? null) ? htmlspecialchars((string) $data['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';
        $body = is_scalar($data['body'] ?? null) ? htmlspecialchars((string) $data['body'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : '';

        return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>'.$title.'</title></head><body><h1>'.$title.'</h1><p>'.$body.'</p></body></html>';
    }
}
