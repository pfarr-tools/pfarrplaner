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

namespace App\Calendar\Services;

use App\Models\Calendar\ServiceRecurrenceException;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Legt dauerhafte Ausnahmen für einzelne Vorkommen einer Terminserie an.
 */
class RecurrenceExceptionService
{
    /**
     * Sagt ein einzelnes Vorkommen dauerhaft ab.
     */
    public function cancelOccurrence(
        Service $service,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt = null,
        ?string $note = null,
    ): ServiceRecurrenceException {
        $startUtc = CarbonImmutable::instance($startsAt)->utc();
        $endUtc = $endsAt !== null ? CarbonImmutable::instance($endsAt)->utc() : null;

        return ServiceRecurrenceException::query()->firstOrCreate(
            [
                'service_id' => $service->getKey(),
                'original_starts_at' => $startUtc,
                'kind' => ServiceRecurrenceException::KIND_CANCEL,
            ],
            [
                'original_ends_at' => $endUtc,
                'note' => $note,
            ],
        );
    }
}
