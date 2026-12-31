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

use App\Calendar\Data\CalendarFeedData;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Erzeugt sichere HTTP-Antworten für read-only Kalenderfeeds mit bedingten Anfragen.
 */
class CalendarFeedResponseService
{
    /**
     * Liefert den Feed mit ETag und beantwortet If-None-Match mit HTTP 304.
     */
    public function respond(Request $request, CalendarFeedData $feed): Response
    {
        $ifNoneMatch = $request->headers->get('If-None-Match');
        if (is_string($ifNoneMatch) && $this->etagMatches($ifNoneMatch, $feed->etag)) {
            return response('', 304, [
                'ETag' => $feed->etag,
                'Cache-Control' => 'private, no-cache, must-revalidate',
            ]);
        }

        return response($feed->content, 200, [
            'Content-Type' => $feed->contentType,
            'ETag' => $feed->etag,
            'Cache-Control' => 'private, no-cache, must-revalidate',
        ]);
    }

    /**
     * Prüft, ob ein If-None-Match-Header den Feed-ETag trifft.
     */
    private function etagMatches(string $header, string $etag): bool
    {
        foreach (explode(',', $header) as $candidate) {
            $value = trim($candidate);
            if ($value === '*') {
                return true;
            }
            if (str_starts_with($value, 'W/')) {
                $value = substr($value, 2);
            }
            if (trim($value, '"') === trim($etag, '"')) {
                return true;
            }
        }

        return false;
    }
}
