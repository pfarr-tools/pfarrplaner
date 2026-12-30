<?php

namespace App\Http\Controllers\DAV\Support;

use Sabre\HTTP\Request;
use Sabre\HTTP\ResponseInterface;
use Sabre\HTTP\Sapi;

/**
 * Verhindert direkte SAPI-Ausgaben von SabreDAV unter Octane/Swoole.
 *
 * Der Controller setzt den echten Sabre-Request und -Response vor dem Aufruf
 * von start(). Diese SAPI liefert nur einen harmlosen Platzhalter für den
 * Server-Konstruktor und verwirft direkte Transportaufrufe, damit Status,
 * Header und Body ausschließlich als Laravel-Response zurückgegeben werden.
 */
final class HeadlessSapi extends Sapi
{
    /**
     * Liefert einen neutralen Platzhalter-Request für die Server-Initialisierung.
     *
     * @return Request Platzhalter-Request ohne Bezug zu PHP-Superglobals.
     */
    public static function getRequest(): Request
    {
        return new Request('GET', '/');
    }

    /**
     * Verwirft direkte SAPI-Ausgabe; die Antwort wird vom Controller übernommen.
     *
     * @param  ResponseInterface  $response  Von SabreDAV erzeugte Antwort.
     * @return void
     */
    public static function sendResponse(ResponseInterface $response)
    {
        // Die Antwort bleibt am Server-Objekt und wird als Laravel-Response geliefert.
    }
}
