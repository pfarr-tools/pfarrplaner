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

use App\Models\Calendar\Occurence;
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

        return ServiceRecurrenceException::query()->updateOrCreate(
            [
                'service_id' => $service->getKey(),
                'original_starts_at' => $startUtc,
            ],
            [
                'kind' => ServiceRecurrenceException::KIND_CANCEL,
                'original_ends_at' => $endUtc,
                'starts_at' => null,
                'ends_at' => null,
                'overrides' => null,
                'note' => $note,
            ],
        );
    }

    /**
     * Sagt ein materialisiertes Vorkommen dauerhaft ab.
     *
     * Bei verschobenen oder überschriebenen Vorkommen wird die ursprüngliche
     * Recurrence-ID aus dem stabilen Serienschlüssel verwendet. Handelt es sich
     * um einen Zusatztermin, wird die zugrunde liegende Ausnahme entfernt.
     */
    public function cancelMaterializedOccurrence(
        Service $service,
        Occurence $occurence,
    ): ?ServiceRecurrenceException {
        $serviceId = $service->getKey();
        $occurenceServiceId = $occurence->service_id;
        if (! is_int($serviceId) && ! is_string($serviceId)) {
            return null;
        }
        if (! is_int($occurenceServiceId) && ! is_string($occurenceServiceId)) {
            return null;
        }
        if ((string) $serviceId !== (string) $occurenceServiceId) {
            return null;
        }
        $key = $occurence->getAttribute('recurrence_key');
        if (is_string($key) && str_starts_with($key, 'add-')) {
            $addition = $this->additionForOccurrence($serviceId, substr($key, 4));
            $addition?->delete();

            return $addition;
        }
        $originalStart = $this->originalStartFromKey($key);
        $matchedException = null;
        if ($originalStart === null) {
            $matchedException = $this->matchingExceptionForOccurrence($service, $occurence);
            if ($matchedException instanceof ServiceRecurrenceException
                && $matchedException->kind === ServiceRecurrenceException::KIND_ADD) {
                $matchedException->delete();

                return $matchedException;
            }
            if ($matchedException?->original_starts_at !== null) {
                $originalStart = CarbonImmutable::instance($matchedException->original_starts_at)->utc();
            }
        }
        $originalStart ??= $occurence->getAttribute('start');
        if (! $originalStart instanceof CarbonInterface) {
            return null;
        }
        $end = $occurence->getAttribute('end');
        if ($matchedException instanceof ServiceRecurrenceException
            && $matchedException->original_ends_at !== null) {
            $end = $matchedException->original_ends_at;
        }

        return $this->cancelOccurrence(
            $service,
            $originalStart,
            $end instanceof CarbonInterface ? $end : null,
        );
    }

    /**
     * Lädt einen Zusatztermin über seine Kennung.
     */
    private function additionForOccurrence(int|string $serviceId, string $exceptionId): ?ServiceRecurrenceException
    {
        return ServiceRecurrenceException::query()
            ->where('service_id', $serviceId)
            ->where('kind', ServiceRecurrenceException::KIND_ADD)
            ->whereKey($exceptionId)
            ->first();
    }

    /**
     * Sucht eine Ausnahme, deren Zielintervall zum materialisierten Vorkommen passt.
     */
    private function matchingExceptionForOccurrence(
        Service $service,
        Occurence $occurence,
    ): ?ServiceRecurrenceException {
        $start = $occurence->getAttribute('start');
        $end = $occurence->getAttribute('end');
        if (! $start instanceof CarbonInterface) {
            return null;
        }
        $startUtc = CarbonImmutable::instance($start)->utc();
        $endUtc = $end instanceof CarbonInterface ? CarbonImmutable::instance($end)->utc() : null;
        foreach ($service->recurrenceExceptions()->orderBy('id')->get() as $exception) {
            $candidateStart = $exception->starts_at ?? $exception->original_starts_at;
            if ($candidateStart === null) {
                continue;
            }
            if (! CarbonImmutable::instance($candidateStart)->utc()->equalTo($startUtc)) {
                continue;
            }
            $candidateEnd = $exception->ends_at ?? $exception->original_ends_at;
            if ($endUtc !== null && $candidateEnd !== null
                && ! CarbonImmutable::instance($candidateEnd)->utc()->equalTo($endUtc)) {
                continue;
            }

            return $exception;
        }

        return null;
    }

    /**
     * Leitet den Ursprungszeitpunkt aus einem lokalen Recurrence-Schlüssel ab.
     */
    private function originalStartFromKey(mixed $key): ?CarbonImmutable
    {
        if (! is_string($key) || preg_match('/^(\d{8})T(\d{6})$/', $key, $matches) !== 1) {
            return null;
        }
        $parsed = CarbonImmutable::createFromFormat(
            '!Ymd\THis',
            $matches[1].'T'.$matches[2],
            'Europe/Berlin',
        );

        return $parsed instanceof CarbonImmutable ? $parsed->utc() : null;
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
