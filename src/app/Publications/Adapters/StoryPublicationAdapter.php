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

namespace App\Publications\Adapters;

use App\Models\Publication;
use App\Publications\Contracts\PublicationAdapter;

/**
 * Delivery-Adapter für die interne Story-Anzeige.
 *
 * Die Anzeige liest die freigegebene Publikation direkt aus der
 * Publikationsschicht; es gibt keinen externen Transport. Der Adapter
 * bestätigt die Zustellung idempotent und eine Rücknahme blendet sie über den
 * Status aus.
 */
class StoryPublicationAdapter implements PublicationAdapter
{
    /**
     * Bestätigt die Zustellung ohne externen Seiteneffekt.
     */
    public function deliver(Publication $publication): ?string
    {
        return 'story-'.$publication->uuid;
    }

    /**
     * Die Rücknahme wirkt ausschließlich über den Publikationsstatus.
     */
    public function withdraw(Publication $publication): void {}
}
