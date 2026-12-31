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

use App\Calendar\Services\RecurrenceService;
use App\Models\Ads\AdConfig;
use App\Models\Calendar\Occurence;
use App\Models\Publication;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Ermittelt aktive Story-Werbetermine über RecurrenceService und Publikationsstatus.
 */
class StoryDisplayService
{
    /**
     * Erzeugt den Dienst mit Recurrence-Expansion.
     */
    public function __construct(private readonly RecurrenceService $recurrences) {}

    /**
     * Liefert alle aktuell laufenden Story-Termine als kompatible Occurence-Objekte.
     *
     * @return Collection<int, Occurence>
     */
    public function activeStories(?CarbonInterface $now = null): Collection
    {
        $reference = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $services = Service::query()
            ->with(['adConfigs', 'location', 'city'])
            ->whereHas('adConfigs', static function (Builder $query): void {
                $query->where('slug', 'story');
            })
            ->get();
        $stories = [];
        foreach ($services as $service) {
            if (! $service instanceof Service) {
                continue;
            }
            $config = $service->adConfigs->firstWhere('slug', 'story');
            if (! $config instanceof AdConfig) {
                continue;
            }
            if ($this->isWithdrawn($config)) {
                continue;
            }
            $offset = max(0, (int) ($config->offset ?? 0));
            $until = $reference->addDays($offset + 1)->endOfDay();
            $result = $this->recurrences->expand($service, $reference, $until, 500);
            foreach ($result->occurrences as $occurrence) {
                $adStart = Carbon::instance($occurrence->startsAt)->subDays($offset)->startOfDay();
                if ($adStart->greaterThan($reference) || $occurrence->endsAt->lessThanOrEqualTo($reference)) {
                    continue;
                }
                $item = new Occurence([
                    'service_id' => $service->getKey(),
                    'start' => $occurrence->startsAt,
                    'end' => $occurrence->endsAt,
                ]);
                $item->setRelation('service', $service);
                $item->setRelation('event', $service);
                $item->setAttribute('adStart', $adStart);
                $stories[] = $item;
            }
        }
        usort($stories, static fn (Occurence $left, Occurence $right): int => $left->start <=> $right->start);

        return collect($stories);
    }

    /**
     * Prüft, ob die letzte Veröffentlichung einer AdConfig zurückgenommen wurde.
     */
    private function isWithdrawn(AdConfig $config): bool
    {
        $key = $config->getKey();
        if (! is_int($key) && ! is_string($key)) {
            return false;
        }
        $latest = Publication::query()
            ->where('source_type', 'ad_config')
            ->where('source_id', (string) $key)
            ->latest('id')
            ->first();
        if (! $latest instanceof Publication) {
            return false;
        }

        return $latest->status === PublicationStatus::WITHDRAWN;
    }
}
