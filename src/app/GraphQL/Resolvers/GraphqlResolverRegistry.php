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

namespace App\GraphQL\Resolvers;

use App\Calendar\Data\CalendarQuery;
use App\Calendar\Enums\CalendarEntryStatus;
use App\Calendar\Services\CalendarEventQueryService;
use App\Calendar\Services\CalendarQueryService;
use App\GraphQL\Auth\GraphqlAuthContext;
use App\GraphQL\Auth\GraphqlAuthorizationService;
use App\GraphQL\Auth\GraphqlRequestContext;
use App\GraphQL\Auth\GraphqlScope;
use App\GraphQL\GraphqlError;
use App\GraphQL\Pagination\CursorCodec;
use App\GraphQL\Support\DocumentAccessService;
use App\GraphQL\Support\DocumentDownloadException;
use App\GraphQL\Support\GraphqlIdCodec;
use App\Models\Calendar\CalendarEntry;
use App\Models\DocumentArtifact;
use App\Models\Location;
use App\Models\Organization;
use App\Models\People\User;
use App\Models\Service;
use App\Models\Tag;
use App\Services\DocumentArtifactService;
use App\Services\DocumentDownloadService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\Pivot;
use LogicException;

/**
 * Explizite Resolver für das veröffentlichte GraphQL-v1-Schema.
 *
 * Jedes Feld wird bewusst auf einen eigenen Resolver ohne automatische
 * Model- oder Relationsveröffentlichung abgebildet. Die Resolver greifen auf
 * gemeinsame Kalender-, Organisations- und Dokumentdienste zurück und enthalten
 * keine konkurrierende Fach- oder Autorisierungslogik.
 */
final class GraphqlResolverRegistry
{
    /**
     * Erzeugt die Registry mit den gemeinsamen Anwendungsdiensten.
     */
    public function __construct(
        private readonly CalendarQueryService $calendarQueries,
        private readonly CalendarEventQueryService $calendarEvents,
        private readonly GraphqlAuthorizationService $authorization,
        private readonly DocumentAccessService $documentAccess,
        private readonly DocumentDownloadService $documentDownloads,
        private readonly DocumentArtifactService $documentArtifacts,
    ) {}

    /**
     * Liefert alle expliziten Feldresolver, indiziert nach `Typ.Feld`.
     *
     * @return array<string, callable>
     */
    public function resolvers(): array
    {
        return [
            'Query.apiVersion' => fn (): string => $this->apiVersion(),
            'Query.viewer' => fn (mixed $source, array $args, mixed $context): GraphqlAuthContext => $this->requireContext($context)->auth,
            'Query.calendarEntries' => fn (mixed $source, array $args, mixed $context): array => $this->calendarEntries($args, $this->requireContext($context)),
            'Query.calendarEntry' => fn (mixed $source, array $args, mixed $context): ?CalendarEntry => $this->calendarEntry($args, $this->requireContext($context)),
            'Query.services' => fn (mixed $source, array $args, mixed $context): array => $this->services($args, $this->requireContext($context)),
            'Query.service' => fn (mixed $source, array $args, mixed $context): ?Service => $this->service($args, $this->requireContext($context)),
            'Query.places' => fn (mixed $source, array $args, mixed $context): array => $this->places($args, $this->requireContext($context)),
            'Query.place' => fn (mixed $source, array $args, mixed $context): ?Location => $this->place($args, $this->requireContext($context)),
            'Query.organizations' => fn (mixed $source, array $args, mixed $context): array => $this->organizations($args, $this->requireContext($context)),
            'Query.organization' => fn (mixed $source, array $args, mixed $context): ?Organization => $this->organization($args, $this->requireContext($context)),
            'Query.document' => fn (mixed $source, array $args, mixed $context): ?DocumentArtifact => $this->document($args, $this->requireContext($context)),

            'Viewer.subjectType' => fn (mixed $source): string => $this->authSource($source)->subjectType(),
            'Viewer.scopes' => fn (mixed $source): array => $this->authSource($source)->scopeStrings(),
            'Viewer.organization' => fn (mixed $source, array $args, mixed $context): ?Organization => $this->viewerOrganization(
                $this->authSource($source),
                $this->requireContext($context),
            ),

            'PageInfo.hasNextPage' => fn (mixed $source): bool => $this->boolMapValue($source, 'hasNextPage'),
            'PageInfo.endCursor' => fn (mixed $source): ?string => $this->nullableStringMapValue($source, 'endCursor'),

            'CalendarEntryConnection.nodes' => fn (mixed $source): array => $this->connectionNodes($source),
            'CalendarEntryConnection.pageInfo' => fn (mixed $source): array => $this->connectionPageInfo($source),
            'ServiceConnection.nodes' => fn (mixed $source): array => $this->connectionNodes($source),
            'ServiceConnection.pageInfo' => fn (mixed $source): array => $this->connectionPageInfo($source),
            'PlaceConnection.nodes' => fn (mixed $source): array => $this->connectionNodes($source),
            'PlaceConnection.pageInfo' => fn (mixed $source): array => $this->connectionPageInfo($source),
            'OrganizationConnection.nodes' => fn (mixed $source): array => $this->connectionNodes($source),
            'OrganizationConnection.pageInfo' => fn (mixed $source): array => $this->connectionPageInfo($source),

            'CalendarEntry.id' => fn (mixed $source): string => GraphqlIdCodec::encode('calendarEntry', $this->entrySource($source)->uuid),
            'CalendarEntry.uid' => fn (mixed $source): string => $this->entrySource($source)->uuid,
            'CalendarEntry.type' => fn (mixed $source): string => $this->entrySource($source)->type,
            'CalendarEntry.sourceType' => fn (mixed $source): string => $this->entrySource($source)->source_type,
            'CalendarEntry.title' => fn (mixed $source): string => $this->entrySource($source)->title,
            'CalendarEntry.description' => fn (mixed $source): string => $this->stringOrEmpty($this->entrySource($source)->description),
            'CalendarEntry.location' => fn (mixed $source): string => $this->stringOrEmpty($this->entrySource($source)->location),
            'CalendarEntry.startsAt' => fn (mixed $source): CarbonInterface => $this->entrySource($source)->starts_at,
            'CalendarEntry.endsAt' => fn (mixed $source): CarbonInterface => $this->entrySource($source)->ends_at,
            'CalendarEntry.allDay' => fn (mixed $source): bool => (bool) $this->entrySource($source)->all_day,
            'CalendarEntry.timezone' => fn (mixed $source): string => $this->entrySource($source)->timezone,
            'CalendarEntry.status' => fn (mixed $source): string => strtoupper($this->entrySource($source)->status->value),
            'CalendarEntry.busy' => fn (mixed $source): bool => (bool) $this->entrySource($source)->busy,
            'CalendarEntry.categories' => fn (mixed $source): array => $this->stringList($this->entrySource($source)->categories),
            'CalendarEntry.seriesUid' => fn (mixed $source): ?string => $this->entrySource($source)->series_uuid,
            'CalendarEntry.recurrenceId' => fn (mixed $source): ?string => $this->entrySource($source)->recurrence_id,
            'CalendarEntry.isException' => fn (mixed $source): bool => (bool) $this->entrySource($source)->is_exception,
            'CalendarEntry.participants' => fn (mixed $source, array $args, mixed $context): array => $this->entryParticipants(
                $this->entrySource($source),
                $this->requireContext($context),
            ),
            'CalendarEntry.places' => fn (mixed $source, array $args, mixed $context): array => $this->entryPlaces($this->entrySource($source), $this->requireContext($context)),
            'CalendarEntry.organizations' => fn (mixed $source, array $args, mixed $context): array => $this->entryOrganizations($this->entrySource($source), $this->requireContext($context)),
            'CalendarEntry.tags' => fn (mixed $source): array => $this->tagList($this->entrySource($source)->tags),

            'CalendarEntryParticipant.person' => fn (mixed $source): User => $this->participantUser($source),
            'CalendarEntryParticipant.role' => fn (mixed $source): string => $this->participantRole($source),

            'Person.id' => fn (mixed $source): string => $this->encodePersonId($this->userSource($source)),
            'Person.displayName' => fn (mixed $source, array $args, mixed $context): string => $this->personDisplayName(
                $this->userSource($source),
                $this->requireContext($context),
            ),

            'Service.id' => fn (mixed $source): string => $this->serviceId($this->serviceSource($source)),
            'Service.title' => fn (mixed $source): string => $this->stringOrEmpty($this->serviceSource($source)->title),
            'Service.description' => fn (mixed $source): string => $this->stringOrEmpty($this->serviceSource($source)->description),
            'Service.date' => fn (mixed $source): CarbonInterface => $this->serviceDate($this->serviceSource($source)),
            'Service.time' => fn (mixed $source): ?string => $this->serviceTime($this->serviceSource($source)),
            'Service.allDay' => fn (mixed $source): bool => (bool) $this->serviceSource($source)->is_allday,
            'Service.place' => fn (mixed $source, array $args, mixed $context): ?Location => $this->servicePlace($this->serviceSource($source), $this->requireContext($context)),
            'Service.organization' => fn (mixed $source, array $args, mixed $context): ?Organization => $this->serviceOrganization($this->serviceSource($source), $this->requireContext($context)),
            'Service.participants' => fn (mixed $source, array $args, mixed $context): array => $this->serviceParticipants(
                $this->serviceSource($source),
                $this->requireContext($context),
            ),
            'Service.tags' => fn (mixed $source): array => $this->tagList($this->serviceSource($source)->tags),

            'Place.id' => fn (mixed $source): string => $this->placeId($this->placeSource($source)),
            'Place.name' => fn (mixed $source): string => $this->stringOrEmpty($this->placeSource($source)->name),
            'Place.cityName' => fn (mixed $source, array $args, mixed $context): string => $this->placeCityName($this->placeSource($source), $this->requireContext($context)),

            'Organization.id' => fn (mixed $source): string => $this->organizationId($this->organizationSource($source)),
            'Organization.name' => fn (mixed $source): string => $this->stringOrEmpty($this->organizationSource($source)->name),
            'Organization.type' => fn (mixed $source): string => $this->stringOrEmpty($this->organizationSource($source)->type),

            'Tag.id' => fn (mixed $source): string => $this->tagId($this->tagSource($source)),
            'Tag.name' => fn (mixed $source): string => $this->stringOrEmpty($this->tagSource($source)->name),

            'Document.id' => fn (mixed $source): string => GraphqlIdCodec::encode('document', $this->documentSource($source)->uuid),
            'Document.filename' => fn (mixed $source): string => $this->documentArtifacts->downloadFilename($this->documentSource($source)),
            'Document.kind' => fn (mixed $source): string => $this->documentSource($source)->kind,
            'Document.mimeType' => fn (mixed $source): string => $this->documentSource($source)->mime_type,
            'Document.size' => fn (mixed $source): int => (int) $this->documentSource($source)->size,
            'Document.checksum' => fn (mixed $source): string => $this->documentSource($source)->checksum,
            'Document.createdAt' => fn (mixed $source): CarbonInterface => $this->documentSource($source)->created_at,
            'Document.download' => fn (mixed $source, array $args, mixed $context): array => $this->documentDownload($this->documentSource($source), $this->requireContext($context)),

            'FileDownload.url' => fn (mixed $source): string => $this->stringMapValue($source, 'url'),
            'FileDownload.expiresAt' => fn (mixed $source): CarbonInterface => $this->carbonMapValue($source, 'expiresAt'),
        ];
    }

    /**
     * Liefert die veröffentlichte API-Vertragsversion.
     */
    private function apiVersion(): string
    {
        $version = config('graphql.api_version', '1.0.0');

        return is_string($version) ? $version : '1.0.0';
    }

    /**
     * Löst autorisierte Kalendereinträge mit begrenzter Cursor-Paginierung auf.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array<string, mixed>
     */
    private function calendarEntries(array $args, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::CALENDARS_READ);
        $calendarContext = $this->authorization->calendarContext($context->auth, $context);
        $filter = $this->filterArgs($args);
        if (($filter['placeIds'] ?? null) !== null) {
            $context->auth->requireScope(GraphqlScope::PLACES_READ);
        }
        if (($filter['organizationIds'] ?? null) !== null) {
            $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        }
        $cityFilter = $this->decodeIdList($filter['cityIds'] ?? null, 'city', true);
        $cityFilter = $this->authorization->effectiveCityFilter($context->auth, $cityFilter, $context);
        $personFilter = $this->authorization->effectivePersonIdFilter(
            $context,
            $this->decodeIdList($filter['personIds'] ?? null, 'person', true),
        );
        $placeFilter = $this->authorization->effectivePlaceIdFilter(
            $context,
            $this->decodeIdList($filter['placeIds'] ?? null, 'place', true),
        );
        $query = new CalendarQuery(
            start: $this->dateArg($args, 'from'),
            end: $this->dateArg($args, 'to'),
            types: $this->stringListArg($filter['types'] ?? null),
            sourceTypes: $this->stringListArg($filter['sourceTypes'] ?? null),
            cityIds: $cityFilter,
            organizationIds: $this->organizationFilter($filter, $context),
            userIds: $personFilter,
            tagIds: $this->decodeIdList($filter['tagIds'] ?? null, 'tag', true),
            statuses: $this->statusArg($filter['statuses'] ?? null),
            busy: $this->nullableBoolArg($filter['busy'] ?? null),
            locationIds: $placeFilter,
        );
        $this->assertAllowedRange($query);
        if ($cityFilter === [] || $personFilter === [] || $placeFilter === [] || $query->organizationIds === []) {
            return $this->emptyConnection();
        }
        [$first, $offset] = $this->pageArgs($args);
        $descending = ($this->stringArg($args, 'order') ?? 'STARTS_AT_ASC') === 'STARTS_AT_DESC';
        $entries = $this->calendarQueries->query($query, $calendarContext, $first + 1, $offset, $descending);
        $visible = [];
        foreach ($entries as $entry) {
            if ($this->authorization->canViewCalendarEntry($context->auth, $entry, $calendarContext, $context)) {
                $visible[] = $entry;
            }
        }
        $hasNext = count($visible) > $first;
        $nodes = array_slice($visible, 0, $first);

        return $this->connection($nodes, $hasNext, $offset, count($nodes));
    }

    /**
     * Liefert einen einzelnen autorisierten Kalendereintrag oder null.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function calendarEntry(array $args, GraphqlRequestContext $context): ?CalendarEntry
    {
        $context->auth->requireScope(GraphqlScope::CALENDARS_READ);
        $id = $this->stringArg($args, 'id');
        $uuid = $id === null ? null : GraphqlIdCodec::decode('calendarEntry', $id);
        if ($uuid === null) {
            return null;
        }
        $calendarContext = $this->authorization->calendarContext($context->auth, $context);
        $entry = $this->calendarQueries->findByUid($uuid, $calendarContext);
        if (! $entry instanceof CalendarEntry) {
            return null;
        }

        return $this->authorization->canViewCalendarEntry($context->auth, $entry, $calendarContext, $context) ? $entry : null;
    }

    /**
     * Löst autorisierte Gottesdienste mit begrenzter Cursor-Paginierung auf.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array<string, mixed>
     */
    private function services(array $args, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::SERVICES_READ);
        $calendarContext = $this->authorization->calendarContext($context->auth, $context);
        $filter = $this->filterArgs($args);
        if (($filter['placeIds'] ?? null) !== null) {
            $context->auth->requireScope(GraphqlScope::PLACES_READ);
        }
        if (($filter['organizationIds'] ?? null) !== null) {
            $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        }
        $cityFilter = $this->decodeIdList($filter['cityIds'] ?? null, 'city', true);
        $cityFilter = $this->authorization->effectiveCityFilter($context->auth, $cityFilter, $context);
        $personFilter = $this->authorization->effectivePersonIdFilter(
            $context,
            $this->decodeIdList($filter['personIds'] ?? null, 'person', true),
        );
        $placeFilter = $this->authorization->effectivePlaceIdFilter(
            $context,
            $this->decodeIdList($filter['placeIds'] ?? null, 'place', true),
        );
        $query = new CalendarQuery(
            start: $this->dateArg($args, 'from'),
            end: $this->dateArg($args, 'to'),
            sourceTypes: ['service'],
            cityIds: $cityFilter,
            organizationIds: $this->organizationFilter($filter, $context),
            userIds: $personFilter,
            tagIds: $this->decodeIdList($filter['tagIds'] ?? null, 'tag', true),
            statuses: $this->statusArg($filter['statuses'] ?? null),
            locationIds: $placeFilter,
        );
        $this->assertAllowedRange($query);
        if ($cityFilter === [] || $personFilter === [] || $placeFilter === [] || $query->organizationIds === []) {
            return $this->emptyConnection();
        }
        [$first, $offset] = $this->pageArgs($args);
        $models = $this->calendarEvents->services(
            $query,
            $calendarContext,
            ['location', 'location.city', 'participants.cities', 'tags'],
            $context->auth->isServiceAccount()
                ? fn (Service $service): bool => $this->authorization->canViewService($context->auth, $service, $context)
                : null,
            false,
            $first + 1,
            null,
            $offset,
            false,
        );
        $list = array_values($models->all());
        $hasNext = count($list) > $first;
        $nodes = array_slice($list, 0, $first);

        return $this->connection($nodes, $hasNext, $offset, count($nodes));
    }

    /**
     * Liefert einen einzelnen autorisierten Gottesdienst oder null.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function service(array $args, GraphqlRequestContext $context): ?Service
    {
        $context->auth->requireScope(GraphqlScope::SERVICES_READ);
        $id = $this->stringArg($args, 'id');
        if ($id === null) {
            return null;
        }
        $rawId = GraphqlIdCodec::decode('service', $id);
        if ($rawId === null || ! ctype_digit($rawId)) {
            return null;
        }
        $calendarContext = $this->authorization->calendarContext($context->auth, $context);
        $service = $this->calendarEvents->serviceById(
            (int) $rawId,
            $calendarContext,
            ['location', 'location.city', 'participants.cities', 'tags'],
            false,
        );
        if (! $service instanceof Service) {
            return null;
        }

        return $this->authorization->canViewService($context->auth, $service, $context) ? $service : null;
    }

    /**
     * Listet freigegebene Orte cursorbasiert auf.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array<string, mixed>
     */
    private function places(array $args, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::PLACES_READ);
        [$first, $offset] = $this->pageArgs($args);
        $models = $this->authorization->visiblePlacesQuery($context->auth, $context)
            ->orderBy('name')
            ->orderBy('id')
            ->skip($offset)
            ->take($first + 1)
            ->get();
        $list = array_values($models->all());
        $hasNext = count($list) > $first;
        $nodes = array_slice($list, 0, $first);

        return $this->connection($nodes, $hasNext, $offset, count($nodes));
    }

    /**
     * Liefert einen einzelnen freigegebenen Ort oder null.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function place(array $args, GraphqlRequestContext $context): ?Location
    {
        $context->auth->requireScope(GraphqlScope::PLACES_READ);
        $id = $this->stringArg($args, 'id');
        $rawId = $id === null ? null : GraphqlIdCodec::decodeInt('place', $id);
        if ($rawId === null) {
            return null;
        }
        $place = Location::query()->with('city')->find($rawId);

        return $place instanceof Location && $this->authorization->canViewPlaceForContext($context, $place) ? $place : null;
    }

    /**
     * Listet freigegebene Organisationen cursorbasiert auf.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array<string, mixed>
     */
    private function organizations(array $args, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        [$first, $offset] = $this->pageArgs($args);
        $models = $this->authorization->visibleOrganizationsQuery($context->auth, $context)
            ->orderBy('name')
            ->orderBy('id')
            ->skip($offset)
            ->take($first + 1)
            ->get();
        $list = array_values($models->all());
        $hasNext = count($list) > $first;
        $nodes = array_slice($list, 0, $first);

        return $this->connection($nodes, $hasNext, $offset, count($nodes));
    }

    /**
     * Liefert eine einzelne freigegebene Organisation oder null.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function organization(array $args, GraphqlRequestContext $context): ?Organization
    {
        $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        $id = $this->stringArg($args, 'id');
        $uuid = $id === null ? null : GraphqlIdCodec::decode('organization', $id);
        if ($uuid === null) {
            return null;
        }
        $organization = Organization::query()->where('uuid', $uuid)->first();

        return $organization instanceof Organization && $this->authorization->canViewOrganizationForContext($context, $organization)
            ? $organization
            : null;
    }

    /**
     * Liefert ein autorisiertes Dokumentartefakt oder null.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function document(array $args, GraphqlRequestContext $context): ?DocumentArtifact
    {
        $context->auth->requireScope(GraphqlScope::DOCUMENTS_READ);
        $id = $this->stringArg($args, 'id');
        $uuid = $id === null ? null : GraphqlIdCodec::decode('document', $id);
        if ($uuid === null) {
            return null;
        }
        $artifact = DocumentArtifact::query()->where('uuid', $uuid)->first();

        return $artifact instanceof DocumentArtifact && $this->documentAccess->canView($context->auth, $artifact, $context)
            ? $artifact
            : null;
    }

    /**
     * Erzeugt die Download-URL erst bei Abfrage des Downloadfeldes.
     *
     * @return array{url: string, expiresAt: CarbonInterface}
     */
    private function documentDownload(DocumentArtifact $artifact, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::DOCUMENTS_READ);
        try {
            $download = $this->documentDownloads->issue($context->auth, $artifact, $context);

            return ['url' => $download->url, 'expiresAt' => $download->expiresAt];
        } catch (DocumentDownloadException $exception) {
            throw GraphqlError::forbidden('Der Download ist für diesen Zugang nicht freigegeben.', $exception);
        }
    }

    /**
     * Liefert die sichtbaren Mitwirkenden eines Kalendereintrags aus vorgeladenen Beziehungen.
     *
     * @return list<array{person: User, role: string}>
     */
    private function entryParticipants(CalendarEntry $entry, GraphqlRequestContext $context): array
    {
        $result = [];
        foreach ($entry->users as $user) {
            if (! $this->authorization->canViewPersonForContext($context, $user)) {
                continue;
            }
            $pivot = $user->getRelation('pivot');
            $role = $pivot instanceof Pivot ? $this->stringOrEmpty($pivot->getAttribute('role')) : '';
            $result[] = ['person' => $user, 'role' => $role !== '' ? $role : 'participant'];
        }

        return $result;
    }

    /**
     * Liefert freigegebene Orte eines Kalendereintrags.
     *
     * @return list<Location>
     */
    private function entryPlaces(CalendarEntry $entry, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::PLACES_READ);
        $result = [];
        foreach ($entry->locations as $location) {
            if ($this->authorization->canViewPlaceForContext($context, $location)) {
                $result[] = $location;
            }
        }

        return $result;
    }

    /**
     * Liefert freigegebene Organisationen eines Kalendereintrags.
     *
     * @return list<Organization>
     */
    private function entryOrganizations(CalendarEntry $entry, GraphqlRequestContext $context): array
    {
        $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        $cityIds = [];
        foreach ($entry->cities as $city) {
            $cityId = $city->getKey();
            if (is_int($cityId) || is_string($cityId)) {
                $cityIds[] = (int) $cityId;
            }
        }
        $byCity = $this->authorization->organizationsByLegacyCity($context);
        $result = [];
        foreach ($cityIds as $cityId) {
            $organization = $byCity[$cityId] ?? null;
            if ($organization instanceof Organization
                && $this->authorization->canViewOrganizationForContext($context, $organization)) {
                $key = $organization->getKey();
                if (is_int($key) || is_string($key)) {
                    $result[(int) $key] = $organization;
                }
            }
        }

        return array_values($result);
    }

    /**
     * Liefert die sichtbaren Mitwirkenden eines Gottesdiensts.
     *
     * @return list<array{person: User, role: string}>
     */
    private function serviceParticipants(Service $service, GraphqlRequestContext $context): array
    {
        $result = [];
        foreach ($service->participants as $user) {
            if (! $this->authorization->canViewPersonForContext($context, $user)) {
                continue;
            }
            $pivot = $user->getRelation('pivot');
            $role = $pivot instanceof Pivot ? $this->stringOrEmpty($pivot->getAttribute('category')) : '';
            $result[] = ['person' => $user, 'role' => $role !== '' ? $role : 'participant'];
        }

        return $result;
    }

    /**
     * Liefert den Ort eines Gottesdiensts nur mit freigegebenem Places-Scope.
     */
    private function servicePlace(Service $service, GraphqlRequestContext $context): ?Location
    {
        $context->auth->requireScope(GraphqlScope::PLACES_READ);
        $locationId = $service->location_id;
        if ($locationId === null) {
            return null;
        }
        $location = $service->relationLoaded('location') ? $service->getRelation('location') : null;
        if (! $location instanceof Location) {
            return null;
        }

        return $this->authorization->canViewPlaceForContext($context, $location) ? $location : null;
    }

    /**
     * Liefert die Organisation eines Gottesdiensts nur mit freigegebenem Organizations-Scope.
     */
    private function serviceOrganization(Service $service, GraphqlRequestContext $context): ?Organization
    {
        $context->auth->requireScope(GraphqlScope::ORGANIZATIONS_READ);
        $cityId = $service->city_id;
        if (! is_int($cityId) && ! is_string($cityId)) {
            return null;
        }
        $organization = $this->authorization->organizationsByLegacyCity($context)[(int) $cityId] ?? null;

        return $organization instanceof Organization
            && $this->authorization->canViewOrganizationForContext($context, $organization)
            ? $organization
            : null;
    }

    /**
     * Liefert den Stadtnamen eines Orts aus vorgeladener Beziehung.
     */
    private function placeCityName(Location $place, GraphqlRequestContext $context): string
    {
        unset($context);

        return $this->authorization->cityNameForLocation($place);
    }

    /**
     * Erzeugt eine Standard-Connection.
     *
     * @param  list<mixed>  $nodes  Seiteneinträge.
     * @return array{nodes: list<mixed>, pageInfo: array{hasNextPage: bool, endCursor: string|null}}
     */
    private function connection(array $nodes, bool $hasNext, int $offset, int $nodeCount): array
    {
        $endCursor = $nodeCount > 0 ? CursorCodec::encode($offset + $nodeCount) : null;

        return [
            'nodes' => $nodes,
            'pageInfo' => [
                'hasNextPage' => $hasNext,
                'endCursor' => $endCursor,
            ],
        ];
    }

    /**
     * Erzeugt eine leere Connection.
     *
     * @return array{nodes: list<mixed>, pageInfo: array{hasNextPage: bool, endCursor: string|null}}
     */
    private function emptyConnection(): array
    {
        return $this->connection([], false, 0, 0);
    }

    /**
     * Liest `first` und `after` mit begrenzter Seitenlänge und Offset.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array{0: int, 1: int}
     */
    private function pageArgs(array $args): array
    {
        $default = config('graphql.limits.default_page_size', 50);
        $maximum = config('graphql.limits.max_page_size', 100);
        $maxPage = is_numeric($maximum) ? max(1, (int) $maximum) : 100;
        $defaultPage = is_numeric($default) ? max(1, min($maxPage, (int) $default)) : 50;
        $firstValue = $args['first'] ?? null;
        if ($firstValue !== null && ! is_int($firstValue)) {
            throw GraphqlError::invalidArgument('first muss eine ganze Zahl sein.');
        }
        $first = is_int($firstValue) ? $firstValue : $defaultPage;
        if ($first < 1 || $first > $maxPage) {
            throw GraphqlError::invalidArgument('first liegt außerhalb des zulässigen Bereichs.');
        }
        $maxOffsetConfig = config('graphql.limits.max_cursor_offset', 10000);
        $maxOffset = is_numeric($maxOffsetConfig) ? max(0, (int) $maxOffsetConfig) : 10000;
        $after = $this->stringArg($args, 'after');
        $offset = CursorCodec::decode($after, $maxOffset);

        return [$first, $offset];
    }

    /**
     * Prüft, ob der Zeitraum die maximal erlaubte Spanne einhält.
     */
    private function assertAllowedRange(CalendarQuery $query): void
    {
        if ($query->end <= $query->start) {
            throw GraphqlError::invalidArgument('to muss nach from liegen.');
        }
        $maxDaysValue = config('graphql.limits.max_range_days', 366);
        $maxDays = is_numeric($maxDaysValue) ? max(1, (int) $maxDaysValue) : 366;
        if ($query->start->diffInSeconds($query->end) > $maxDays * 86400) {
            throw GraphqlError::invalidArgument('Der angefragte Zeitraum ist zu groß.');
        }
    }

    /**
     * Liest einen DateTime-Parameter als UTC-Zeitpunkt.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     */
    private function dateArg(array $args, string $key): CarbonImmutable
    {
        $value = $args[$key] ?? null;
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }
        if (is_string($value) && $value !== '') {
            return CarbonImmutable::parse($value)->utc();
        }

        throw GraphqlError::invalidArgument($key.' ist erforderlich.');
    }

    /**
     * Liest den Filter als assoziatives Array.
     *
     * @param  array<array-key, mixed>  $args  GraphQL-Argumente.
     * @return array<array-key, mixed>
     */
    private function filterArgs(array $args): array
    {
        $filter = $args['filter'] ?? null;

        return is_array($filter) ? $filter : [];
    }

    /**
     * Dekodiert eine opake ID-Liste für einen erwarteten Typ.
     *
     * @param  mixed  $value  Rohwert aus Filter oder Argument.
     * @return list<int|string>|null
     */
    private function decodeIdList(mixed $value, string $type, bool $asInt): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            throw GraphqlError::invalidArgument('ID-Liste ist ungültig.');
        }
        $result = [];
        foreach ($value as $raw) {
            if (! is_string($raw)) {
                throw GraphqlError::invalidArgument('ID-Liste enthält ungültigen Wert.');
            }
            $decoded = $asInt ? GraphqlIdCodec::decodeInt($type, $raw) : GraphqlIdCodec::decode($type, $raw);
            if ($decoded === null) {
                throw GraphqlError::invalidArgument('ID in Liste ist ungültig.');
            }
            $result[] = $decoded;
        }

        return $result;
    }

    /**
     * Wandelt sichtbare Organisationsfilter in interne Datenbankschlüssel um.
     *
     * @param  array<array-key, mixed>  $filter  Filterargumente.
     * @return list<int>|null
     */
    private function organizationFilter(array $filter, GraphqlRequestContext $context): ?array
    {
        $decoded = $this->decodeIdList($filter['organizationIds'] ?? null, 'organization', false);
        if ($decoded === null) {
            return null;
        }
        $uuids = [];
        foreach ($decoded as $uuid) {
            if (is_string($uuid)) {
                $uuids[] = $uuid;
            }
        }

        return $this->authorization->effectiveOrganizationIdFilter($context, $uuids);
    }

    /**
     * Wandelt Statusargumente in fachliche Enum-Werte um.
     *
     * @param  mixed  $value  Rohwert aus Filter.
     * @return list<CalendarEntryStatus>|null
     */
    private function statusArg(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            throw GraphqlError::invalidArgument('Statusfilter ist ungültig.');
        }
        $result = [];
        foreach ($value as $raw) {
            if (! is_string($raw)) {
                throw GraphqlError::invalidArgument('Statusfilter enthält ungültigen Wert.');
            }
            $status = CalendarEntryStatus::tryFrom(strtolower($raw));
            if ($status === null) {
                throw GraphqlError::invalidArgument('Unbekannter Status im Filter.');
            }
            $result[] = $status;
        }

        return $result;
    }

    /**
     * Normalisiert eine optionale String-Liste aus Argumenten.
     *
     * @param  mixed  $value  Rohwert.
     * @return list<string>|null
     */
    private function stringListArg(mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value)) {
            throw GraphqlError::invalidArgument('Listenfilter ist ungültig.');
        }
        $result = [];
        foreach ($value as $item) {
            if (! is_string($item)) {
                throw GraphqlError::invalidArgument('Listenfilter enthält ungültigen Wert.');
            }
            $result[] = $item;
        }

        return $result;
    }

    /**
     * Liest einen optionalen booleschen Filterwert.
     */
    private function nullableBoolArg(mixed $value): ?bool
    {
        return is_bool($value) ? $value : null;
    }

    /**
     * Liest einen optionalen String aus Argumenten.
     *
     * @param  array<array-key, mixed>  $args  Argumente.
     */
    private function stringArg(array $args, string $key): ?string
    {
        $value = $args[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Liefert den GraphQL-Anfragekontext oder bricht bei falscher Bindung ab.
     */
    private function requireContext(mixed $context): GraphqlRequestContext
    {
        if (! $context instanceof GraphqlRequestContext) {
            throw new LogicException('GraphQL-Anfragekontext fehlt.');
        }

        return $context;
    }

    /**
     * Liefert die Connection-Knoten als Liste.
     *
     * @return list<mixed>
     */
    private function connectionNodes(mixed $source): array
    {
        if (! is_array($source) || ! is_array($source['nodes'] ?? null)) {
            return [];
        }
        $nodes = [];
        foreach ($source['nodes'] as $node) {
            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * Liefert die PageInfo einer Connection.
     *
     * @return array<string, mixed>
     */
    private function connectionPageInfo(mixed $source): array
    {
        if (! is_array($source) || ! is_array($source['pageInfo'] ?? null)) {
            return ['hasNextPage' => false, 'endCursor' => null];
        }
        $info = $source['pageInfo'];
        $hasNext = $info['hasNextPage'] ?? false;
        $endCursor = $info['endCursor'] ?? null;

        return [
            'hasNextPage' => is_bool($hasNext) ? $hasNext : false,
            'endCursor' => is_string($endCursor) ? $endCursor : null,
        ];
    }

    /**
     * Liest einen booleschen Wert aus einer Quelle.
     */
    private function boolMapValue(mixed $source, string $key): bool
    {
        if (! is_array($source)) {
            return false;
        }
        $value = $source[$key] ?? false;

        return is_bool($value) ? $value : false;
    }

    /**
     * Liest einen optionalen String aus einer Quelle.
     */
    private function nullableStringMapValue(mixed $source, string $key): ?string
    {
        if (! is_array($source)) {
            return null;
        }
        $value = $source[$key] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * Liest einen erforderlichen String aus einer Quelle.
     */
    private function stringMapValue(mixed $source, string $key): string
    {
        if (! is_array($source)) {
            throw new LogicException('Quellwert ist ungültig.');
        }
        $value = $source[$key] ?? null;
        if (! is_string($value)) {
            throw new LogicException('Quellwert ist ungültig.');
        }

        return $value;
    }

    /**
     * Liest einen Carbon-Wert aus einer Quelle.
     */
    private function carbonMapValue(mixed $source, string $key): CarbonInterface
    {
        if (! is_array($source)) {
            throw new LogicException('Quellwert ist ungültig.');
        }
        $value = $source[$key] ?? null;
        if (! $value instanceof CarbonInterface) {
            throw new LogicException('Quellwert ist ungültig.');
        }

        return $value;
    }

    /**
     * Liefert den Auth-Kontext als Viewer-Quelle.
     */
    private function authSource(mixed $source): GraphqlAuthContext
    {
        if (! $source instanceof GraphqlAuthContext) {
            throw new LogicException('Viewer-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert einen Kalendereintrag als Quelle.
     */
    private function entrySource(mixed $source): CalendarEntry
    {
        if (! $source instanceof CalendarEntry) {
            throw new LogicException('Kalendereintrag-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert einen Gottesdienst als Quelle.
     */
    private function serviceSource(mixed $source): Service
    {
        if (! $source instanceof Service) {
            throw new LogicException('Gottesdienst-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert einen Ort als Quelle.
     */
    private function placeSource(mixed $source): Location
    {
        if (! $source instanceof Location) {
            throw new LogicException('Orts-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert eine Organisation als Quelle.
     */
    private function organizationSource(mixed $source): Organization
    {
        if (! $source instanceof Organization) {
            throw new LogicException('Organisations-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert einen Tag als Quelle.
     */
    private function tagSource(mixed $source): Tag
    {
        if (! $source instanceof Tag) {
            throw new LogicException('Tag-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert ein Dokumentartefakt als Quelle.
     */
    private function documentSource(mixed $source): DocumentArtifact
    {
        if (! $source instanceof DocumentArtifact) {
            throw new LogicException('Dokument-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liefert eine Person als Quelle.
     */
    private function userSource(mixed $source): User
    {
        if (! $source instanceof User) {
            throw new LogicException('Personen-Quelle ist ungültig.');
        }

        return $source;
    }

    /**
     * Liest die Person aus einem Mitwirkenden-Array.
     */
    private function participantUser(mixed $source): User
    {
        if (! is_array($source) || ! ($source['person'] ?? null) instanceof User) {
            throw new LogicException('Mitwirkenden-Quelle ist ungültig.');
        }

        return $source['person'];
    }

    /**
     * Liest die Rolle aus einem Mitwirkenden-Array.
     */
    private function participantRole(mixed $source): string
    {
        if (! is_array($source)) {
            throw new LogicException('Mitwirkenden-Quelle ist ungültig.');
        }
        $role = $source['role'] ?? null;

        return is_string($role) ? $role : 'participant';
    }

    /**
     * Erzeugt die stabile opake ID einer Person.
     */
    private function encodePersonId(User $user): string
    {
        $key = $user->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new LogicException('Personen-ID fehlt.');
        }

        return GraphqlIdCodec::encode('person', $key);
    }

    /**
     * Erzeugt den freigegebenen Anzeigenamen einer Person ohne Kontakt- oder Kontodaten.
     */
    private function personDisplayName(User $user, GraphqlRequestContext $context): string
    {
        if (! $this->authorization->canViewPersonForContext($context, $user)) {
            throw GraphqlError::forbidden('Die Person ist für diesen Zugang nicht freigegeben.');
        }
        $parts = [];
        foreach ([$user->title, $user->first_name, $user->last_name] as $part) {
            if (is_string($part) && trim($part) !== '') {
                $parts[] = trim($part);
            }
        }

        return trim(implode(' ', $parts));
    }

    /**
     * Liefert die gebundene Organisation eines Dienstkontos nur mit Organisations-Scope.
     */
    private function viewerOrganization(GraphqlAuthContext $auth, GraphqlRequestContext $context): ?Organization
    {
        if (! $auth->hasScope(GraphqlScope::ORGANIZATIONS_READ)) {
            return null;
        }
        $organization = $auth->organization;
        if (! $organization instanceof Organization) {
            return null;
        }

        return $this->authorization->canViewOrganizationForContext($context, $organization)
            ? $organization
            : null;
    }

    /**
     * Erzeugt die stabile opake ID eines Gottesdiensts.
     */
    private function serviceId(Service $service): string
    {
        $key = $service->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new LogicException('Gottesdienst-ID fehlt.');
        }

        return GraphqlIdCodec::encode('service', $key);
    }

    /**
     * Liefert das Datumsfeld eines Gottesdiensts.
     */
    private function serviceDate(Service $service): CarbonInterface
    {
        $date = $service->date;
        if (! $date instanceof CarbonInterface) {
            throw new LogicException('Gottesdienst hat kein Datum.');
        }

        return $date;
    }

    /**
     * Liefert die Uhrzeit eines Gottesdiensts normalisiert auf HH:MM.
     */
    private function serviceTime(Service $service): ?string
    {
        if ((bool) $service->is_allday) {
            return null;
        }
        $time = $service->time;
        if (is_string($time) && trim($time) !== '') {
            return substr(trim($time), 0, 5);
        }
        $date = $service->date;

        return $date instanceof CarbonInterface ? $date->format('H:i') : null;
    }

    /**
     * Erzeugt die stabile opake ID eines Orts.
     */
    private function placeId(Location $place): string
    {
        $key = $place->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new LogicException('Orts-ID fehlt.');
        }

        return GraphqlIdCodec::encode('place', $key);
    }

    /**
     * Erzeugt die stabile opake ID einer Organisation.
     */
    private function organizationId(Organization $organization): string
    {
        return GraphqlIdCodec::encode('organization', $organization->uuid);
    }

    /**
     * Erzeugt die stabile opake ID eines Tags.
     */
    private function tagId(Tag $tag): string
    {
        $key = $tag->getKey();
        if (! is_int($key) && ! is_string($key)) {
            throw new LogicException('Tag-ID fehlt.');
        }

        return GraphqlIdCodec::encode('tag', $key);
    }

    /**
     * Wandelt eine Tag-Sammlung in eine Liste um.
     *
     * @param  iterable<mixed>  $tags  Tags.
     * @return list<Tag>
     */
    private function tagList(iterable $tags): array
    {
        $result = [];
        foreach ($tags as $tag) {
            if ($tag instanceof Tag) {
                $result[] = $tag;
            }
        }

        return $result;
    }

    /**
     * Wandelt einen optionalen Textwert in einen String um.
     */
    private function stringOrEmpty(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Wandelt eine optionale String-Liste in eine reine Stringliste um.
     *
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }
        $result = [];
        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
