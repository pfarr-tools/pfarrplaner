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

use App\Contracts\Outbox\OutboxHandler;
use RuntimeException;

/**
 * Outbox-Handler für die idempotente Zustellung einer Publikation.
 */
class PublicationDeliveryHandler implements OutboxHandler
{
    /**
     * Erzeugt den Handler mit dem Publikationsdienst.
     */
    public function __construct(private readonly PublicationService $publications) {}

    /**
     * Stellt die referenzierte Publikation zu.
     *
     * @param  array<string, mixed>  $payload  Outbox-Nutzdaten mit Publikations-ID.
     */
    public function handle(array $payload): void
    {
        $id = $payload['publication_id'] ?? null;
        if (! is_int($id) && ! (is_string($id) && is_numeric($id))) {
            throw new RuntimeException('Publikations-ID fehlt in Outbox-Nutzlast.');
        }
        $this->publications->deliver((int) $id);
    }
}
