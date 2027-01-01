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

namespace App\Services;

use App\Calendar\Data\CalendarAccessContext;
use App\Calendar\Data\CalendarFeedData;
use App\Calendar\Data\CalendarQuery;
use App\Calendar\Serialization\ICalendarSerializer;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\CalendarProjectionService;
use App\Calendar\Services\CalendarQueryService;
use App\Models\Calendar\CalendarEntry;
use App\Models\People\User;
use App\Models\Service;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bündelt Projektion, autorisierte Abfrage und Legacy-kompatible ICS-Ausgabe.
 */
class CalendarFeedService
{
    /**
     * Erzeugt den Dienst für Kalenderfeeds.
     */
    public function __construct(
        private readonly CalendarProjectionService $projection,
        private readonly CalendarQueryService $queries,
        private readonly CalendarAccessService $access,
        private readonly ICalendarSerializer $serializer,
        private readonly CalendarFeedResponseService $responses,
    ) {}

    /**
     * Stellt sicher, dass die benötigten Quelltypen projiziert sind.
     *
     * @param  list<string>|null  $sourceTypes  Zu prüfende Quelltypen.
     */
    public function ensureProjected(?array $sourceTypes = null): void
    {
        $this->projection->ensureProjected($sourceTypes);
    }

    /**
     * Liefert autorisierte Kalendereinträge für eine Abfrage.
     *
     * @param  CalendarAccessContext|null  $context  Optional vorab aufgelöster Zugriffskontext.
     * @return EloquentCollection<int, CalendarEntry>
     */
    public function query(User $user, CalendarQuery $query, ?CalendarAccessContext $context = null): EloquentCollection
    {
        $this->ensureProjected($query->sourceTypes);

        return $this->queries->query($query, $context ?? $this->access->forUser($user));
    }

    /**
     * Erzeugt einen ICS-Feed für einzelne Gottesdienstmodelle, etwa als Mail-Anhang.
     *
     * @param  iterable<Service>  $services  Gottesdienste.
     */
    public function renderServices(iterable $services, string $scheme = 'service'): CalendarFeedData
    {
        $this->ensureProjected(['service']);
        $ids = [];
        foreach ($services as $service) {
            if (! $service instanceof Service) {
                continue;
            }
            $id = $service->getKey();
            if (! is_int($id) && ! is_string($id)) {
                continue;
            }
            $this->projection->projectSource('service', (string) $id);
            $ids[(string) $id] = true;
        }
        if ($ids === []) {
            return $this->renderLegacy([], $scheme);
        }
        $entries = CalendarEntry::query()
            ->where('source_type', 'service')
            ->whereIn('source_id', array_keys($ids))
            ->orderBy('starts_at')
            ->orderBy('id')
            ->get();

        return $this->renderLegacy($entries, $scheme);
    }

    /**
     * Erzeugt einen ICS-Feed mit Legacy-kompatiblen UIDs.
     *
     * @param  iterable<CalendarEntry>  $entries  Autorisierte Einträge.
     */
    public function renderLegacy(iterable $entries, string $scheme = 'service', ?string $domain = null): CalendarFeedData
    {
        $configuredUrl = config('app.url');
        $url = is_string($configuredUrl) && $configuredUrl !== '' ? $configuredUrl : url('/');
        $host = $domain ?? (parse_url($url, PHP_URL_HOST) ?: 'pfarrplaner');
        $content = $this->serializer->serializeModelsWithUids(
            $entries,
            function (CalendarEntry $entry) use ($scheme, $host): string {
                if ($entry->source_type === 'absence' || $scheme === 'absence') {
                    return $entry->source_id.'@absences.'.$host;
                }
                if ($entry->source_type === 'service') {
                    if (str_starts_with($entry->source_key, 'add-')) {
                        return $entry->source_id.'--'.$entry->source_key.'@'.$host;
                    }

                    return $entry->source_id.'@'.$host;
                }

                return $entry->uuid.'@'.$host;
            },
        );

        return new CalendarFeedData($content, $this->serializer->etag($content));
    }

    /**
     * Erzeugt die HTTP-Antwort mit ETag und Conditional GET.
     */
    public function respond(Request $request, CalendarFeedData $feed): Response
    {
        return $this->responses->respond($request, $feed);
    }
}
