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
 * Vertrag für typisierte Datenprovider der Dokumentenpipeline.
 */
interface DocumentDataProvider
{
    /**
     * Liefert den stabilen Schlüssel des Providers für Snapshots.
     */
    public function key(): string;

    /**
     * Liefert die normalisierten Daten für einen Renderer.
     *
     * @param  array<string, mixed>  $parameters  Anfrageparameter.
     * @return array<string, mixed>
     */
    public function provide(array $parameters): array;
}
