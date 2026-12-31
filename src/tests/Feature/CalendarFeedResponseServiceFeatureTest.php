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

namespace Tests\Feature;

use App\Calendar\Data\CalendarFeedData;
use App\Services\CalendarFeedResponseService;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Prüft ETag-, Cache-Control- und Conditional-GET-Verhalten für Kalenderfeeds.
 */
class CalendarFeedResponseServiceFeatureTest extends TestCase
{
    public function test_feed_response_sets_headers_and_handles_if_none_match(): void
    {
        $feed = new CalendarFeedData("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n", '"abc123"');
        $service = app(CalendarFeedResponseService::class);

        $response = $service->respond(Request::create('/ical/feed', 'GET'), $feed);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame($feed->content, $response->getContent());
        self::assertSame('text/calendar; charset=utf-8', $response->headers->get('Content-Type'));
        self::assertSame('"abc123"', $response->headers->get('ETag'));
        self::assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));

        $notModified = $service->respond(
            Request::create('/ical/feed', 'GET', [], [], [], ['HTTP_IF_NONE_MATCH' => 'W/"abc123"']),
            $feed,
        );
        self::assertSame(304, $notModified->getStatusCode());
        self::assertSame('', $notModified->getContent());

        $changed = $service->respond(
            Request::create('/ical/feed', 'GET', [], [], [], ['HTTP_IF_NONE_MATCH' => '"other"']),
            $feed,
        );
        self::assertSame(200, $changed->getStatusCode());
    }
}
