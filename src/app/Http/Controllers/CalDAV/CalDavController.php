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

namespace App\Http\Controllers\CalDAV;

use App\CalDAV\Data\CalendarCollectionData;
use App\CalDAV\Data\CalendarObjectData;
use App\CalDAV\Data\DavPaths;
use App\CalDAV\Data\DavPropertyName;
use App\CalDAV\Data\DavResource;
use App\CalDAV\Data\DavResponseEntry;
use App\CalDAV\Data\PropfindRequest;
use App\CalDAV\Data\ReportRequest;
use App\CalDAV\Enums\DavReportType;
use App\CalDAV\Enums\DavResourceType;
use App\CalDAV\Enums\PropfindMode;
use App\CalDAV\Exceptions\DavException;
use App\CalDAV\Services\CalDavSyncService;
use App\CalDAV\Services\CalendarCatalogService;
use App\CalDAV\Services\CalendarObjectFilter;
use App\CalDAV\Services\DavPropertyService;
use App\CalDAV\Services\ResourceResolver;
use App\CalDAV\Xml\DavXmlRequestParser;
use App\CalDAV\Xml\DavXmlResponseBuilder;
use App\Http\Controllers\Controller;
use App\Models\People\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Nativer, schreibgeschützter CalDAV-Endpunkt innerhalb des Laravel-Lifecycles.
 */
class CalDavController extends Controller
{
    /** Angekündigte DAV-Fähigkeiten ohne Schreib-, Locking- oder Scheduling-Funktionen. */
    private const DAV_CAPABILITIES = '1, calendar-access, sync-collection';

    /** Cache-Control für authentifizierte DAV-Antworten. */
    private const PRIVATE_CACHE_CONTROL = 'private, no-cache, must-revalidate';

    /**
     * Erzeugt den Controller mit den CalDAV-Protokolldiensten.
     */
    public function __construct(
        private readonly ResourceResolver $resolver,
        private readonly CalendarCatalogService $catalog,
        private readonly DavPropertyService $properties,
        private readonly DavXmlRequestParser $parser,
        private readonly DavXmlResponseBuilder $builder,
        private readonly CalendarObjectFilter $filter,
        private readonly CalDavSyncService $sync,
    ) {}

    /**
     * Verteilt eine DAV-Anfrage anhand der HTTP-Methode.
     */
    public function handle(Request $request): Response
    {
        try {
            $user = $request->user();
            if (! $user instanceof User) {
                $appName = config('app.name');
                $realm = is_string($appName) && $appName !== '' ? $appName : 'Pfarrplaner';

                return $this->errorResponse(new DavException(401, null, 'Authentifizierung erforderlich.', [
                    'WWW-Authenticate' => 'Basic realm="'.$realm.' DAV"',
                ]));
            }
            $method = strtoupper($request->method());

            return match ($method) {
                'OPTIONS' => $this->handleOptions($request, $user),
                'PROPFIND' => $this->handlePropfind($request, $user),
                'REPORT' => $this->handleReport($request, $user),
                'GET' => $this->handleGet($request, $user, false),
                'HEAD' => $this->handleGet($request, $user, true),
                default => $this->handleUnsupportedMethod($request, $user),
            };
        } catch (DavException $exception) {
            return $this->errorResponse($exception);
        } catch (Throwable $exception) {
            report($exception);

            return $this->errorResponse(new DavException(500, null, 'DAV-Anfrage fehlgeschlagen.'));
        }
    }

    /**
     * Beantwortet OPTIONS mit den tatsächlich unterstützten Methoden.
     */
    private function handleOptions(Request $request, User $user): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());

        return response('', 200, [
            'Allow' => implode(', ', $this->allowedMethods($resource)),
            'DAV' => self::DAV_CAPABILITIES,
            'Content-Length' => '0',
            'Cache-Control' => self::PRIVATE_CACHE_CONTROL,
        ]);
    }

    /**
     * Beantwortet PROPFIND für Depth 0 und 1.
     */
    private function handlePropfind(Request $request, User $user): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        $depthHeader = $request->headers->get('Depth');
        $depth = is_string($depthHeader) && trim($depthHeader) !== ''
            ? strtolower(trim($depthHeader))
            : '0';
        if ($depth === 'infinity') {
            throw new DavException(403, '{DAV:}propfind-finite-depth', 'Unbegrenzte Tiefe wird nicht unterstützt.');
        }
        if ($depth !== '0' && $depth !== '1') {
            throw new DavException(400, null, 'Ungültiger Depth-Header.');
        }
        $propfind = $this->parser->parsePropfind($request->getContent());
        $resources = [$resource];
        if ($depth === '1' && $resource->isCollection()) {
            $resources = array_merge($resources, $this->resolver->children($user, $resource));
        }
        $entries = [];
        foreach ($resources as $current) {
            $entries[] = $this->responseEntry($current, $user, $propfind);
        }

        return $this->xmlResponse($this->builder->multistatus($entries), 207);
    }

    /**
     * Beantwortet REPORT-Anfragen für Kalender-Collections.
     */
    private function handleReport(Request $request, User $user): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        $isCalendar = $resource->type === DavResourceType::CALENDAR && $resource->calendar instanceof CalendarCollectionData;
        $isObject = $resource->type === DavResourceType::OBJECT && $resource->object instanceof CalendarObjectData;
        if (! $isCalendar && ! $isObject) {
            throw new DavException(405, '{DAV:}method-not-allowed', 'REPORT ist nur für Kalender-Collections und Kalenderobjekte zulässig.', [
                'Allow' => implode(', ', $this->allowedMethods($resource)),
            ]);
        }
        $depthHeader = $request->headers->get('Depth');
        if (is_string($depthHeader) && trim($depthHeader) !== '') {
            $depth = strtolower(trim($depthHeader));
            if ($depth !== '0' && $depth !== '1') {
                throw new DavException(400, null, 'Ungültiger Depth-Header.');
            }
        }
        $report = $this->parser->parseReport($request->getContent());
        if ($isObject) {
            return $this->xmlResponse($this->builder->multistatus(
                $this->objectReportEntries($resource, $user, $report),
            ), 207);
        }
        if (! $resource->calendar instanceof CalendarCollectionData) {
            throw new DavException(500, null, 'Kalender-Metadaten fehlen.');
        }
        $calendar = $resource->calendar;
        $entries = [];
        $syncToken = null;
        switch ($report->type) {
            case DavReportType::CALENDAR_QUERY:
                $filter = $report->filter;
                $objects = $this->catalog->objectsFor($user, $calendar, $filter?->start, $filter?->end);
                foreach ($objects as $object) {
                    if ($this->filter->matches($object, $filter)) {
                        $entries[] = $this->objectEntry($user, $calendar, $object, $report->properties, $report->mode);
                    }
                }
                break;
            case DavReportType::CALENDAR_MULTIGET:
                $max = config('caldav.max_multiget', 1000);
                $limit = is_numeric($max) ? max(1, (int) $max) : 1000;
                if (count($report->hrefs) > $limit) {
                    throw new DavException(413, null, 'Zu viele Multiget-HREFs.');
                }
                $entries = $this->multigetEntries($user, $calendar, $report);
                break;
            case DavReportType::SYNC_COLLECTION:
                $objects = $this->catalog->objectsFor($user, $calendar);
                $result = $this->sync->sync($calendar, $user, $objects, $report->syncToken);
                $changeCount = count($result->changedObjects) + count($result->deletedUris);
                if ($report->limit !== null && $changeCount > $report->limit) {
                    throw new DavException(507, '{DAV:}number-of-matches-within-limits', 'Ergebnis überschreitet das angeforderte Limit.');
                }
                foreach ($result->changedObjects as $object) {
                    $entries[] = $this->objectEntry($user, $calendar, $object, $report->properties, $report->mode);
                }
                foreach ($result->deletedUris as $deletedUri) {
                    $entries[] = DavResponseEntry::status(
                        DavPaths::object($this->email($user), $calendar->slug, $deletedUri),
                        404,
                    );
                }
                $syncToken = $result->syncToken;
                break;
        }

        return $this->xmlResponse($this->builder->multistatus($entries, $syncToken), 207);
    }

    /**
     * Beantwortet Reports, die direkt auf ein Kalenderobjekt zielen.
     *
     * @return list<DavResponseEntry>
     */
    private function objectReportEntries(DavResource $resource, User $user, ReportRequest $report): array
    {
        $calendar = $resource->calendar;
        $object = $resource->object;
        if (! $calendar instanceof CalendarCollectionData || ! $object instanceof CalendarObjectData) {
            throw new DavException(404, null, 'Kalenderobjekt nicht gefunden.');
        }
        if ($report->type === DavReportType::CALENDAR_QUERY) {
            return $this->filter->matches($object, $report->filter)
                ? [$this->objectEntry($user, $calendar, $object, $report->properties, $report->mode)]
                : [];
        }
        if ($report->type === DavReportType::CALENDAR_MULTIGET) {
            $entries = [];
            foreach ($report->hrefs as $href) {
                $path = parse_url($href, PHP_URL_PATH);
                if (is_string($path) && $path === $resource->path) {
                    $entries[] = $this->objectEntry($user, $calendar, $object, $report->properties, $report->mode);
                } else {
                    $entries[] = DavResponseEntry::status($href, 404);
                }
            }

            return $entries;
        }

        throw new DavException(403, '{DAV:}supported-report', 'REPORT wird für Kalenderobjekte nicht unterstützt.');
    }

    /**
     * Liefert ein Kalenderobjekt per GET oder HEAD inklusive Conditional Requests.
     */
    private function handleGet(Request $request, User $user, bool $head): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        if ($resource->type !== DavResourceType::OBJECT || ! $resource->object instanceof CalendarObjectData) {
            $method = $head ? 'HEAD' : 'GET';
            throw new DavException(405, '{DAV:}method-not-allowed', $method.' ist nur für Kalenderobjekte zulässig.', [
                'Allow' => implode(', ', $this->allowedMethods($resource)),
            ]);
        }
        $object = $resource->object;
        $etag = $object->etag;
        $lastModified = $object->lastModified;
        $baseHeaders = [
            'ETag' => $etag,
            'Last-Modified' => $object->lastModifiedHeader(),
            'Cache-Control' => self::PRIVATE_CACHE_CONTROL,
        ];
        $ifNoneMatch = $request->headers->get('If-None-Match');
        if (is_string($ifNoneMatch) && $this->etagMatches($ifNoneMatch, $etag)) {
            return response('', 304, $baseHeaders);
        }
        $ifModifiedSince = $request->headers->get('If-Modified-Since');
        if (! is_string($ifNoneMatch) && is_string($ifModifiedSince)) {
            $timestamp = strtotime($ifModifiedSince);
            if ($timestamp !== false && $timestamp >= $lastModified) {
                return response('', 304, $baseHeaders);
            }
        }
        $headers = $baseHeaders + [
            'Content-Type' => $object->contentType(),
            'Content-Length' => (string) $object->size(),
        ];

        return response($head ? '' : $object->calendarData, 200, $headers);
    }

    /**
     * Lehnt Schreib- und unbekannte HTTP-Methoden mit 405 ab.
     */
    private function handleUnsupportedMethod(Request $request, User $user): Response
    {
        $allowed = ['OPTIONS', 'PROPFIND'];
        try {
            $allowed = $this->allowedMethods($this->resolver->resolve($user, $request->getPathInfo()));
        } catch (DavException) {
            // Auch unbekannte Pfade erhalten für Schreibmethoden eine klare 405-Antwort.
        }
        $exception = new DavException(405, '{DAV:}method-not-allowed', 'Methode wird nicht unterstützt.', [
            'Allow' => implode(', ', $allowed),
        ]);

        return $this->errorResponse($exception);
    }

    /**
     * Erstellt einen Response-Eintrag für eine Ressource.
     */
    private function responseEntry(DavResource $resource, User $user, PropfindRequest $propfind): DavResponseEntry
    {
        $selected = $this->properties->select($resource, $user, $propfind->properties, $propfind->mode);

        return new DavResponseEntry($resource->path, $selected['properties'], $selected['notFound']);
    }

    /**
     * Erstellt einen Response-Eintrag für ein Kalenderobjekt.
     *
     * @param  list<DavPropertyName>  $properties  Angeforderte Eigenschaften.
     */
    private function objectEntry(
        User $user,
        CalendarCollectionData $calendar,
        CalendarObjectData $object,
        array $properties,
        PropfindMode $mode = PropfindMode::PROPS,
    ): DavResponseEntry {
        $resource = new DavResource(
            DavResourceType::OBJECT,
            DavPaths::object($this->email($user), $calendar->slug, $object->uri),
            $object->uri,
            $this->email($user),
            $calendar,
            $object,
        );
        $selected = $this->properties->select($resource, $user, $properties, $mode);

        return new DavResponseEntry($resource->path, $selected['properties'], $selected['notFound']);
    }

    /**
     * Erstellt die Multiget-Antworten inklusive sicherer 404-Fälle.
     *
     * @return list<DavResponseEntry>
     */
    private function multigetEntries(
        User $user,
        CalendarCollectionData $calendar,
        ReportRequest $report,
    ): array {
        $calendarPath = DavPaths::calendar($this->email($user), $calendar->slug);
        /** @var array<int, string|null> $relativeByIndex */
        $relativeByIndex = [];
        /** @var array<string, true> $wanted */
        $wanted = [];
        foreach ($report->hrefs as $index => $href) {
            $relative = $this->relativeObjectUri($href, $calendarPath);
            $relativeByIndex[$index] = $relative;
            if ($relative !== null) {
                $wanted[$relative] = true;
            }
        }
        $objects = $wanted === []
            ? []
            : $this->catalog->objectsForUris($user, $calendar, array_keys($wanted));
        $byUri = [];
        foreach ($objects as $object) {
            $byUri[$object->uri] = $object;
        }
        $entries = [];
        foreach ($report->hrefs as $index => $href) {
            $relative = $relativeByIndex[$index] ?? null;
            if ($relative === null || ! isset($byUri[$relative])) {
                $entries[] = DavResponseEntry::status($href, 404);

                continue;
            }
            $entries[] = $this->objectEntry($user, $calendar, $byUri[$relative], $report->properties, $report->mode);
        }

        return $entries;
    }

    /**
     * Ermittelt die Objekt-URI innerhalb des angegebenen Kalenders aus einem HREF.
     */
    private function relativeObjectUri(string $href, string $calendarPath): ?string
    {
        $hrefPath = parse_url($href, PHP_URL_PATH);
        if (! is_string($hrefPath) || $hrefPath === '' || ! str_starts_with($hrefPath, $calendarPath)) {
            return null;
        }
        $relative = rawurldecode(substr($hrefPath, strlen($calendarPath)));
        if ($relative === '' || str_contains($relative, '/') || str_contains($relative, '\\')
            || str_contains($relative, "\0") || $relative === '.' || $relative === '..') {
            return null;
        }

        return $relative;
    }

    /**
     * Liefert die erlaubten HTTP-Methoden einer Ressource.
     *
     * @return list<string>
     */
    private function allowedMethods(DavResource $resource): array
    {
        return match ($resource->type) {
            DavResourceType::OBJECT => ['OPTIONS', 'PROPFIND', 'GET', 'HEAD'],
            DavResourceType::CALENDAR => ['OPTIONS', 'PROPFIND', 'REPORT'],
            DavResourceType::ROOT, DavResourceType::PRINCIPAL, DavResourceType::CALENDAR_HOME => ['OPTIONS', 'PROPFIND'],
        };
    }

    /**
     * Prüft, ob ein If-None-Match-Header den aktuellen ETag trifft.
     */
    private function etagMatches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed === '*') {
                return true;
            }
            if (str_starts_with($trimmed, 'W/')) {
                $trimmed = substr($trimmed, 2);
            }
            if (trim($trimmed, '"') === trim($etag, '"')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Liefert die E-Mail-Adresse eines Kontos.
     */
    private function email(User $user): string
    {
        return (string) ($user->email ?? '');
    }

    /**
     * Erzeugt eine XML-Antwort mit passendem Content-Type.
     *
     * @param  array<string, string>  $headers  Zusätzliche HTTP-Header.
     */
    private function xmlResponse(string $xml, int $status, array $headers = []): Response
    {
        $headers['Content-Type'] = 'application/xml; charset=utf-8';
        $headers['Cache-Control'] ??= self::PRIVATE_CACHE_CONTROL;

        return response($xml, $status, $headers);
    }

    /**
     * Erzeugt eine sichere DAV-Fehlerantwort.
     */
    private function errorResponse(DavException $exception): Response
    {
        return $this->xmlResponse(
            $this->builder->error($exception->condition),
            $exception->status,
            $exception->headers,
        );
    }
}
