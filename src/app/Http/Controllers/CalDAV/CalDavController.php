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

        return response('', 200)
            ->header('Allow', implode(', ', $this->allowedMethods($resource)))
            ->header('DAV', '1, 3, calendar-access')
            ->header('Content-Length', '0');
    }

    /**
     * Beantwortet PROPFIND für Depth 0 und 1.
     */
    private function handlePropfind(Request $request, User $user): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        $depthHeader = $request->headers->get('Depth');
        $depth = is_string($depthHeader) && $depthHeader !== '' ? trim($depthHeader) : '0';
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
        if ($resource->type !== DavResourceType::CALENDAR || ! $resource->calendar instanceof CalendarCollectionData) {
            throw new DavException(405, null, 'REPORT ist nur für Kalender-Collections zulässig.');
        }
        $calendar = $resource->calendar;
        $report = $this->parser->parseReport($request->getContent());
        $objects = $this->catalog->objectsFor($user, $calendar);
        $entries = [];
        $syncToken = null;
        switch ($report->type) {
            case DavReportType::CALENDAR_QUERY:
                foreach ($objects as $object) {
                    if ($this->filter->matches($object, $report->filter)) {
                        $entries[] = $this->objectEntry($user, $calendar, $object, $report->properties);
                    }
                }
                break;
            case DavReportType::CALENDAR_MULTIGET:
                $max = config('caldav.max_multiget', 1000);
                $limit = is_numeric($max) ? max(1, (int) $max) : 1000;
                if (count($report->hrefs) > $limit) {
                    throw new DavException(413, null, 'Zu viele Multiget-HREFs.');
                }
                $entries = $this->multigetEntries($user, $calendar, $objects, $report);
                break;
            case DavReportType::SYNC_COLLECTION:
                $result = $this->sync->sync($calendar, $user, $objects, $report->syncToken);
                foreach ($result->changedObjects as $object) {
                    $entries[] = $this->objectEntry($user, $calendar, $object, $report->properties);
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
     * Liefert ein Kalenderobjekt per GET oder HEAD inklusive Conditional Requests.
     */
    private function handleGet(Request $request, User $user, bool $head): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        if ($resource->type !== DavResourceType::OBJECT || ! $resource->object instanceof CalendarObjectData) {
            throw new DavException(405, null, 'GET ist nur für Kalenderobjekte zulässig.');
        }
        $object = $resource->object;
        $etag = $object->etag;
        $lastModified = $object->lastModified;
        $ifNoneMatch = $request->headers->get('If-None-Match');
        if (is_string($ifNoneMatch) && $this->etagMatches($ifNoneMatch, $etag)) {
            return response('', 304, [
                'ETag' => $etag,
                'Last-Modified' => $object->lastModifiedHeader(),
                'Cache-Control' => 'private, no-cache, must-revalidate',
            ]);
        }
        $ifModifiedSince = $request->headers->get('If-Modified-Since');
        if (! is_string($ifNoneMatch) && is_string($ifModifiedSince)) {
            $timestamp = strtotime($ifModifiedSince);
            if ($timestamp !== false && $timestamp >= $lastModified) {
                return response('', 304, [
                    'ETag' => $etag,
                    'Last-Modified' => $object->lastModifiedHeader(),
                    'Cache-Control' => 'private, no-cache, must-revalidate',
                ]);
            }
        }
        $headers = [
            'Content-Type' => $object->contentType(),
            'ETag' => $etag,
            'Last-Modified' => $object->lastModifiedHeader(),
            'Cache-Control' => 'private, no-cache, must-revalidate',
            'Content-Length' => (string) $object->size(),
        ];

        return response($head ? '' : $object->calendarData, 200, $headers);
    }

    /**
     * Lehnt Schreib- und unbekannte HTTP-Methoden mit 405 ab.
     */
    private function handleUnsupportedMethod(Request $request, User $user): Response
    {
        $resource = $this->resolver->resolve($user, $request->getPathInfo());
        $exception = new DavException(405, '{DAV:}method-not-allowed', 'Methode wird nicht unterstützt.', [
            'Allow' => implode(', ', $this->allowedMethods($resource)),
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
    ): DavResponseEntry {
        $resource = new DavResource(
            DavResourceType::OBJECT,
            DavPaths::object($this->email($user), $calendar->slug, $object->uri),
            $object->uri,
            $this->email($user),
            $calendar,
            $object,
        );
        $selected = $this->properties->select($resource, $user, $properties, PropfindMode::PROPS);

        return new DavResponseEntry($resource->path, $selected['properties'], $selected['notFound']);
    }

    /**
     * Erstellt die Multiget-Antworten inklusive sicherer 404-Fälle.
     *
     * @param  list<CalendarObjectData>  $objects  Objekte des Kalenders.
     * @return list<DavResponseEntry>
     */
    private function multigetEntries(
        User $user,
        CalendarCollectionData $calendar,
        array $objects,
        ReportRequest $report,
    ): array {
        $byUri = [];
        foreach ($objects as $object) {
            $byUri[$object->uri] = $object;
        }
        $calendarPath = DavPaths::calendar($this->email($user), $calendar->slug);
        $entries = [];
        foreach ($report->hrefs as $href) {
            $hrefPath = parse_url($href, PHP_URL_PATH);
            if (! is_string($hrefPath) || $hrefPath === '' || ! str_starts_with($hrefPath, $calendarPath)) {
                $entries[] = DavResponseEntry::status($href, 404);

                continue;
            }
            $relative = rawurldecode(substr($hrefPath, strlen($calendarPath)));
            if ($relative === '' || str_contains($relative, '/') || ! isset($byUri[$relative])) {
                $entries[] = DavResponseEntry::status($href, 404);

                continue;
            }
            $entries[] = $this->objectEntry($user, $calendar, $byUri[$relative], $report->properties);
        }

        return $entries;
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
