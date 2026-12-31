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

namespace App\Documents\Contracts;

/**
 * Vertrag für spezialisierte Dokumentrenderer.
 */
interface DocumentRenderer
{
    /**
     * Liefert den Artefakttyp.
     */
    public function kind(): string;

    /**
     * Liefert den MIME-Typ des erzeugten Inhalts.
     */
    public function mimeType(): string;

    /**
     * Rendert die normalisierten Daten in den Zielinhalt.
     *
     * @param  array<string, mixed>  $data  Vom Provider gelieferte Daten.
     */
    public function render(array $data): string;
}
