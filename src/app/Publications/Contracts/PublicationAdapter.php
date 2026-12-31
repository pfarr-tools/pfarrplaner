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

namespace App\Publications\Contracts;

use App\Models\Publication;

/**
 * Vertrag für idempotente Delivery-Adapter je Publikationskanal.
 */
interface PublicationAdapter
{
    /**
     * Liefert die externe Kennung der zugestellten Veröffentlichung zurück.
     */
    public function deliver(Publication $publication): ?string;

    /**
     * Nimmt eine bereits zugestellte Veröffentlichung zurück.
     */
    public function withdraw(Publication $publication): void;
}
