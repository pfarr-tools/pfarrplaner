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

namespace App\CalDAV\Data;

/**
 * Kanonische Pfade der virtuellen CalDAV-Ressourcen.
 */
final class DavPaths
{
    /**
     * Liefert den Root-Pfad des DAV-Endpunkts.
     */
    public static function root(): string
    {
        return '/dav/';
    }

    /**
     * Liefert den Principal-Pfad eines Kalenderkontos.
     */
    public static function principal(string $email): string
    {
        return '/dav/principals/'.$email.'/';
    }

    /**
     * Liefert den Calendar-Home-Pfad eines Kalenderkontos.
     */
    public static function calendarHome(string $email): string
    {
        return '/dav/calendars/'.$email.'/';
    }

    /**
     * Liefert den Pfad einer Kalender-Collection.
     */
    public static function calendar(string $email, string $slug): string
    {
        return '/dav/calendars/'.$email.'/'.$slug.'/';
    }

    /**
     * Liefert den Pfad eines Kalenderobjekts.
     */
    public static function object(string $email, string $slug, string $objectUri): string
    {
        return self::calendar($email, $slug).$objectUri;
    }
}
