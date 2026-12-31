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

    /**
     * Verschiebt ein Vorkommen dauerhaft unter Beibehaltung seiner Ursprungsidentität.
     */
    public function moveOccurrence(
        Service $service,
        CarbonInterface $originalStartsAt,
        CarbonInterface $newStartsAt,
        ?CarbonInterface $newEndsAt = null,
        ?string $note = null,
    ): ServiceRecurrenceException {
        $originalUtc = CarbonImmutable::instance($originalStartsAt)->utc();
        $startsUtc = CarbonImmutable::instance($newStartsAt)->utc();
        $endsUtc = $newEndsAt !== null
            ? CarbonImmutable::instance($newEndsAt)->utc()
            : $startsUtc->addHour();

        return ServiceRecurrenceException::query()->updateOrCreate(
            [
                'service_id' => $service->getKey(),
                'original_starts_at' => $originalUtc,
            ],
            [
                'kind' => ServiceRecurrenceException::KIND_MOVE,
                'starts_at' => $startsUtc,
                'ends_at' => $endsUtc,
                'note' => $note,
            ],
        );
    }

    /**
     * Speichert abweichende Eigenschaften für ein einzelnes Vorkommen.
     *
     * @param  array<string, mixed>  $overrides  Überschriebene Felder.
     */
    public function overrideOccurrence(
        Service $service,
        CarbonInterface $originalStartsAt,
        array $overrides,
        ?string $note = null,
    ): ServiceRecurrenceException {
        $originalUtc = CarbonImmutable::instance($originalStartsAt)->utc();

        return ServiceRecurrenceException::query()->updateOrCreate(
            [
                'service_id' => $service->getKey(),
                'original_starts_at' => $originalUtc,
            ],
            [
                'kind' => ServiceRecurrenceException::KIND_OVERRIDE,
                'overrides' => $overrides,
                'note' => $note,
            ],
        );
    }

    /**
     * Fügt einen ausdrücklich gewünschten Zusatztermin zu einer Serie hinzu.
     */
    public function addOccurrence(
        Service $service,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        ?string $note = null,
    ): ServiceRecurrenceException {
        $startUtc = CarbonImmutable::instance($startsAt)->utc();
        $endUtc = CarbonImmutable::instance($endsAt)->utc();

        return ServiceRecurrenceException::query()->firstOrCreate(
            [
                'service_id' => $service->getKey(),
                'original_starts_at' => $startUtc,
                'kind' => ServiceRecurrenceException::KIND_ADD,
            ],
            [
                'original_ends_at' => $endUtc,
                'starts_at' => $startUtc,
                'ends_at' => $endUtc,
                'note' => $note,
            ],
        );
    }
}
