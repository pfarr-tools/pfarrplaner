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

namespace App\Documents\Providers;

use App\Documents\Contracts\DocumentDataProvider;
use RuntimeException;

/**
 * Typisierter Datenprovider für bereits normalisierte Dokumentdaten.
 */
class ArrayDocumentDataProvider implements DocumentDataProvider
{
    /**
     * Erzeugt den Provider mit stabilem Schlüssel und unveränderlichen Daten.
     *
     * @param  array<string, mixed>  $data  Normalisierte Dokumentdaten.
     */
    public function __construct(
        private readonly string $providerKey,
        private readonly array $data,
    ) {
        if (trim($this->providerKey) === '') {
            throw new RuntimeException('Dokument-Datenprovider benötigt einen Schlüssel.');
        }
    }

    /**
     * Liefert den stabilen Schlüssel des Providers für Snapshots.
     */
    public function key(): string
    {
        return $this->providerKey;
    }

    /**
     * Liefert die normalisierten Daten für einen Renderer.
     *
     * @param  array<string, mixed>  $parameters  Anfrageparameter.
     * @return array<string, mixed>
     */
    public function provide(array $parameters): array
    {
        return $this->data;
    }
}
