<?php

namespace App\Http\Controllers\DAV\Support;

use Illuminate\Http\Request as LaravelRequest;
use Sabre\HTTP\Request as SabreRequest;
use Sabre\HTTP\ResponseInterface as SabreResponseInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Übersetzt zwischen Laravel-HTTP-Requests/-Responses und SabreDAV.
 *
 * Die Brücke überträgt Request-Target, Methode, Header, Body und HTTP-Version
 * explizit, ohne globale PHP-Superglobals oder prozessweite Zustände zu
 * verändern. Antworten werden inklusive mehrwertiger Header und Body in eine
 * echte Symfony/Laravel-Response überführt.
 */
final class SabreHttpBridge
{
    /**
     * Erzeugt einen Sabre-Request aus dem aktuellen Laravel-Request.
     *
     * @param  LaravelRequest  $request  Eingehender Laravel-Request.
     * @return SabreRequest Expliziter Sabre-Request ohne SAPI-Globals.
     */
    public static function toSabreRequest(LaravelRequest $request): SabreRequest
    {
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            $normalized = [];
            foreach ($values as $value) {
                if (is_string($value)) {
                    $normalized[] = $value;
                }
            }
            if ($normalized !== []) {
                $headers[$name] = $normalized;
            }
        }

        if ($request->headers->get('Authorization') === null) {
            $username = $request->getUser();
            $password = $request->getPassword();
            if (is_string($username) && is_string($password)) {
                $headers['Authorization'] = ['Basic '.base64_encode($username.':'.$password)];
            }
        }

        $sabreRequest = new SabreRequest(
            $request->getMethod(),
            $request->getRequestUri(),
            $headers,
            $request->getContent()
        );
        $sabreRequest->setPostData($request->request->all());
        $sabreRequest->setAbsoluteUrl($request->getSchemeAndHttpHost().$request->getRequestUri());

        $protocolVersion = $request->getProtocolVersion();
        if (is_string($protocolVersion) && in_array($protocolVersion, ['1.0', '1.1', '2.0'], true)) {
            $sabreRequest->setHttpVersion($protocolVersion);
        }

        $sabreRequest->setRawServerData([
            'REQUEST_METHOD' => $request->getMethod(),
            'REQUEST_URI' => $request->getRequestUri(),
            'HTTP_HOST' => $request->getHttpHost(),
            'HTTPS' => $request->isSecure() ? 'on' : 'off',
        ]);

        return $sabreRequest;
    }

    /**
     * Überführt eine SabreDAV-Antwort in eine Symfony/Laravel-Response.
     *
     * @param  SabreResponseInterface  $response  Von SabreDAV erzeugte Antwort.
     * @return Response Laravel-kompatible Antwort mit Status, Headern und Body.
     */
    public static function toLaravelResponse(SabreResponseInterface $response): Response
    {
        $body = $response->getBody();
        $content = $response->getBodyAsString();
        if (is_resource($body)) {
            fclose($body);
        }

        $headers = [];
        foreach ($response->getHeaders() as $name => $values) {
            if (! is_string($name) || ! is_array($values)) {
                continue;
            }
            $normalized = [];
            foreach ($values as $value) {
                if (is_string($value)) {
                    $normalized[] = $value;
                }
            }
            if ($normalized !== []) {
                $headers[$name] = $normalized;
            }
        }

        $status = $response->getStatus();
        $laravelResponse = new Response(
            $content,
            $status >= 100 && $status <= 599 ? $status : Response::HTTP_INTERNAL_SERVER_ERROR,
            $headers
        );

        $httpVersion = $response->getHttpVersion();
        if (in_array($httpVersion, ['1.0', '1.1'], true)) {
            $laravelResponse->setProtocolVersion($httpVersion);
        }

        return $laravelResponse;
    }
}
