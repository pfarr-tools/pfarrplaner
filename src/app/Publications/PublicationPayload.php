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

namespace App\Publications;

/**
 * Unveränderlicher, kanalneutraler Publikationsinhalt.
 */
final readonly class PublicationPayload
{
    /**
     * @param  array<string, mixed>  $target  Kanalspezifische Zielangaben.
     * @param  array<string, mixed>  $metadata  Zusätzliche freigegebene Metadaten.
     */
    public function __construct(
        public string $sourceType,
        public string $sourceId,
        public string $channel,
        public string $title,
        public string $body,
        public array $target = [],
        public array $metadata = [],
    ) {}

    /**
     * Exportiert die Nutzlast als JSON-kompatibles Array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source_type' => $this->sourceType,
            'source_id' => $this->sourceId,
            'channel' => $this->channel,
            'title' => $this->title,
            'body' => $this->body,
            'target' => $this->target,
            'metadata' => $this->metadata,
        ];
    }
}
