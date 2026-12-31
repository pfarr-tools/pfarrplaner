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

namespace App\Contracts\Outbox;

/**
 * Vertrag für idempotente Handler, die von der persistenten Outbox zugestellt werden.
 */
interface OutboxHandler
{
    /**
     * Führt den Seiteneffekt für die übergebenen Nutzdaten aus.
     *
     * @param  array<string, mixed>  $payload  Serialisierbare Nutzdaten.
     */
    public function handle(array $payload): void;
}
