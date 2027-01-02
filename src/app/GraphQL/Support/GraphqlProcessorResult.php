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

namespace App\GraphQL\Support;

/**
 * Ergebnis der GraphQL-Verarbeitung mit HTTP-Status, Körper und Zusatzheadern.
 */
final readonly class GraphqlProcessorResult
{
    /**
     * Erzeugt das Verarbeitungsergebnis.
     *
     * @param  array<string, mixed>  $body  GraphQL-Antwortkörper.
     * @param  array<string, string>  $headers  Zusätzliche HTTP-Header.
     */
    public function __construct(
        public int $status,
        public array $body,
        public array $headers = [],
        public ?int $complexity = null,
    ) {}
}
