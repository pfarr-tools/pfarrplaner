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

namespace App\Tools;

use RuntimeException;

/**
 * Fetches remote files from validated public HTTP(S) URLs only.
 */
class SafeRemoteFileFetcher
{
    /** @var int Maximale Größe des heruntergeladenen Inhalts in Bytes. */
    private const MAX_BYTES = 10 * 1024 * 1024;

    /**
     * Validates a user supplied URL and fetches its content.
     *
     * @param  string  $url  Vom Benutzer übergebene URL.
     * @return string Heruntergeladener Inhalt.
     */
    public static function fetch(string $url): string
    {
        $safeUrl = self::validatedUrl($url);

        $context = stream_context_create([
            'http' => [
                'follow_location' => 0,
                'max_redirects' => 0,
                'timeout' => 10,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $content = file_get_contents($safeUrl, false, $context, 0, self::MAX_BYTES + 1);
        if ($content === false || strlen($content) > self::MAX_BYTES) {
            throw new RuntimeException('Die Datei konnte nicht geladen werden oder ist zu groß.');
        }

        return $content;
    }

    /**
     * Validates the URL against SSRF and removes the file taint mark.
     *
     * @psalm-taint-escape file
     *
     * @param  string  $url  Zu validierende URL.
     * @return string Validierte URL.
     */
    private static function validatedUrl(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw new RuntimeException('Ungültige URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new RuntimeException('Es sind nur http- und https-URLs erlaubt.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Zugangsdaten in URLs sind nicht erlaubt.');
        }

        $addresses = gethostbynamel($host);
        if ($addresses === false || $addresses === []) {
            throw new RuntimeException('Der Host konnte nicht aufgelöst werden.');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('Private oder reservierte Adressen sind nicht erlaubt.');
            }
        }

        return $url;
    }
}
