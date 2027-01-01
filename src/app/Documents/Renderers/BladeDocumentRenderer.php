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
 * Spezialisierter Renderer, der eine vorhandene Blade-Ansicht in Artefakte überführt.
 */
class BladeDocumentRenderer implements DocumentRenderer
{
    /**
     * Erzeugt den Renderer für eine vorhandene Blade-Ansicht.
     */
    public function __construct(
        private readonly string $view,
        private readonly string $artifactKind = 'html',
        private readonly string $mimeType = 'text/html',
    ) {}

    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string
    {
        return $this->artifactKind;
    }

    /**
     * Liefert den MIME-Typ.
     */
    public function mimeType(): string
    {
        return $this->mimeType;
    }

    /**
     * Rendert die Blade-Ansicht mit den gelieferten Daten.
     *
     * @param  array<string, mixed>  $data  Vom Provider gelieferte Daten.
     */
    public function render(array $data): string
    {
        /** @var view-string $view */
        $view = $this->view;

        return view($view, $data)->render();
    }
}
