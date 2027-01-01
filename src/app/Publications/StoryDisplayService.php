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

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarEventQueryService;
use App\Calendar\Services\RecurrenceService;
use App\Models\Ads\AdConfig;
use App\Models\Calendar\Occurence;
use App\Models\People\User;
use App\Models\Publication;
use App\Models\Service;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Ermittelt aktive Story-Werbetermine über RecurrenceService und Publikations-Snapshots.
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
     * Aktive Publikations-Snapshots bestimmen Anzeigetext, Titel und Vorlauf;
     * zurückgenommene oder fehlgeschlagene Publikationen werden ausgeblendet.
     * Fehlt eine Publikation, bleibt die Legacy-AdConfig als Rückfall erhalten.
     *
     * @return Collection<int, Occurence>
     */
    public function activeStories(?CarbonInterface $now = null): Collection
    {
        $reference = $now !== null ? CarbonImmutable::instance($now) : CarbonImmutable::now();
        $maxOffset = 0;
        foreach (AdConfig::query()->where('slug', 'story')->pluck('offset') as $offset) {
            if (is_numeric($offset)) {
                $maxOffset = max($maxOffset, (int) $offset);
            }
        }
        $windowEnd = $reference->addDays(max(30, $maxOffset + 2))->endOfDay()->utc();
        $actor = Auth::user();
        $services = app(CalendarEventQueryService::class)->services(
            new CalendarQuery(
                start: $reference->copy()->subDay()->utc(),
                end: $windowEnd,
                sourceTypes: ['service'],
                includeRecurring: true,
            ),
            app(CalendarAccessService::class)->forUser($actor instanceof User ? $actor : null),
            filter: static fn (Service $service): bool => $service->adConfigs->contains('slug', 'story'),
        );
        $configIds = [];
        foreach ($services as $service) {
            if (! $service instanceof Service) {
                continue;
            }
            $config = $service->adConfigs->firstWhere('slug', 'story');
            if ($config instanceof AdConfig) {
                $configIds[] = $this->identifier($config->getKey());
            }
        }
        $publications = $this->latestPublications($configIds);
        $stories = [];
        foreach ($services as $service) {
            if (! $service instanceof Service) {
                continue;
            }
            $config = $service->adConfigs->firstWhere('slug', 'story');
            if (! $config instanceof AdConfig) {
                continue;
            }
            $publication = $publications[$this->identifier($config->getKey())] ?? null;
            if ($publication instanceof Publication && $this->isSuppressed($publication)) {
                continue;
            }
            $offset = $this->offset($config, $publication);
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
                if ($publication instanceof Publication) {
                    $text = $this->payloadString($publication, 'body');
                    if ($text !== null) {
                        $item->setAttribute('adPublicationText', $text);
                    }
                    $title = $this->payloadString($publication, 'title');
                    if ($title !== null) {
                        $item->setAttribute('adPublicationTitle', $title);
                    }
                }
                $stories[] = $item;
            }
        }
        usort($stories, static fn (Occurence $left, Occurence $right): int => $left->start <=> $right->start);

        return collect($stories);
    }

    /**
     * Lädt die jeweils letzte Story-Publikation je AdConfig.
     *
     * @param  list<string>  $configIds  Kennungen der Story-Konfigurationen.
     * @return array<string, Publication> Letzte Publikation je Quellkennung.
     */
    private function latestPublications(array $configIds): array
    {
        if ($configIds === []) {
            return [];
        }
        $latest = [];
        foreach (Publication::query()
            ->where('source_type', 'ad_config')
            ->where('channel', 'story')
            ->whereIn('source_id', $configIds)
            ->orderByDesc('id')
            ->get() as $publication) {
            if (! $publication instanceof Publication) {
                continue;
            }
            $key = $this->identifier($publication->source_id);
            if ($key !== '' && ! isset($latest[$key])) {
                $latest[$key] = $publication;
            }
        }

        return $latest;
    }

    /**
     * Prüft, ob eine Publikation ihre Anzeige unterdrückt.
     */
    private function isSuppressed(Publication $publication): bool
    {
        return $publication->status === PublicationStatus::WITHDRAWN
            || $publication->status === PublicationStatus::FAILED;
    }

    /**
     * Liest den Vorlauf aus dem Publikations-Snapshot und fällt auf AdConfig zurück.
     */
    private function offset(AdConfig $config, ?Publication $publication): int
    {
        if ($publication instanceof Publication) {
            $metadata = $publication->payload['metadata'] ?? null;
            $offset = is_array($metadata) ? ($metadata['offset'] ?? null) : null;
            if (is_int($offset) || (is_string($offset) && is_numeric($offset))) {
                return max(0, (int) $offset);
            }
        }

        return max(0, (int) ($config->offset ?? 0));
    }

    /**
     * Liest einen nichtleeren Textwert aus dem gespeicherten Payload.
     */
    private function payloadString(Publication $publication, string $key): ?string
    {
        $value = $publication->payload[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Normalisiert eine Kennung als Text.
     */
    private function identifier(mixed $value): string
    {
        if (is_int($value) || (is_string($value) && $value !== '')) {
            return (string) $value;
        }

        return '';
    }
}
