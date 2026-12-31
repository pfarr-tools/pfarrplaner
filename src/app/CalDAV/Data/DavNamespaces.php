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
 * Zentrale XML-Namespaces und Präfixe für das native CalDAV-Protokoll.
 */
final class DavNamespaces
{
    public const DAV = 'DAV:';

    public const CALDAV = 'urn:ietf:params:xml:ns:caldav';

    public const CALENDARSERVER = 'http://calendarserver.org/ns/';

    public const ICAL = 'http://apple.com/ns/ical/';

    /**
     * Liefert das XML-Präfix für einen bekannten Namespace.
     */
    public static function prefix(string $namespace): string
    {
        return match ($namespace) {
            self::DAV => 'd',
            self::CALDAV => 'c',
            self::CALENDARSERVER => 'cs',
            self::ICAL => 'ical',
            default => '',
        };
    }

    /**
     * Baut einen qualifizierten Elementnamen mit bekanntem oder lokalem Präfix.
     */
    public static function qualifiedName(string $namespace, string $localName): string
    {
        $prefix = self::prefix($namespace);

        return $prefix === '' ? $localName : $prefix.':'.$localName;
    }
}
