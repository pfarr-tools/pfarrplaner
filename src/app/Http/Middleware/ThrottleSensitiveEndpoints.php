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

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Begrenzt automatisierte Zugriffe auf sicherheitsrelevante Endpunkte.
 *
 * Die Grenzwerte werden zur Laufzeit aus `auth.anti_automation` gelesen. Die
 * Middleware ergänzt die bereits vorhandenen, engeren Limits einzelner Routen;
 * sie ersetzt oder lockert diese nicht. Nur Anfragen, die einer der definierten
 * Kategorien zugeordnet werden können, werden gezählt.
 */
class ThrottleSensitiveEndpoints
{
    /** HTTP-Methoden, die als schreibender API-Zugriff gelten. */
    private const WRITE_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /**
     * Zählt die Anfrage und antwortet bei Überschreitung mit einem klaren 429.
     *
     * @param  Request  $request  Eingehende Anfrage.
     * @param  Closure(Request): Response  $next  Fortsetzung der Middleware-Kette.
     * @return Response Antwort der Anwendung oder HTTP 429 mit Retry-After.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $category = $this->categoryFor($request);

        if ($category === null || config('auth.anti_automation.enabled') !== true) {
            return $next($request);
        }

        $attempts = $this->attemptsFor($category);
        if ($attempts < 1) {
            return $next($request);
        }

        $key = $category.'|'.($request->ip() ?? 'unknown');

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            return $this->tooManyRequestsResponse($request, $key, $attempts);
        }

        RateLimiter::increment($key, $this->decayFor($category));

        /** @var Response $response */
        $response = $next($request);
        $this->addLimitHeaders($response, $key, $attempts);

        return $response;
    }

    /**
     * Ordnet eine Anfrage einer konfigurierbaren Limit-Kategorie zu.
     *
     * Der öffentliche Health-Check bleibt ausgenommen, damit Monitoring und
     * Deployment-Smoke-Tests nicht durch das allgemeine API-Limit beeinflusst
     * werden. Anmelde- und Passkey-Routen besitzen bereits eigene, engere
     * Limits; das zusätzliche Limit ist bewusst höher angesetzt.
     *
     * @param  Request  $request  Eingehende Anfrage.
     * @return string|null Kategoriename oder null, wenn kein Limit gilt.
     */
    private function categoryFor(Request $request): ?string
    {
        $path = '/'.ltrim($request->path(), '/');
        $routeName = $request->route()?->getName();
        $name = is_string($routeName) ? $routeName : '';

        if (str_starts_with($path, '/api/') && $path !== '/api/health') {
            return in_array($request->method(), self::WRITE_METHODS, true)
                ? 'api_write'
                : 'api_read';
        }

        if (str_starts_with($path, '/opfer/')) {
            return 'offering';
        }

        if (str_starts_with($path, '/anmelden/')
            || ($name === 'report.embed' && $request->has('name'))) {
            return 'registration';
        }

        if ($name === 'login'
            || str_starts_with($name, 'login.')
            || str_starts_with($name, 'passkey.login')) {
            return 'login';
        }

        return null;
    }

    /**
     * Liest die erlaubte Anzahl von Anfragen für eine Kategorie.
     *
     * @param  string  $category  Kategoriename aus {@see categoryFor()}.
     * @return int Erlaubte Anfragen; 0 deaktiviert die Kategorie.
     */
    private function attemptsFor(string $category): int
    {
        $attempts = config('auth.anti_automation.limits.'.$category.'.attempts');

        return is_numeric($attempts) ? max(0, (int) $attempts) : 0;
    }

    /**
     * Liest das Zeitfenster einer Kategorie in Sekunden.
     *
     * @param  string  $category  Kategoriename aus {@see categoryFor()}.
     * @return int Zeitfenster in Sekunden, mindestens eine Sekunde.
     */
    private function decayFor(string $category): int
    {
        $decay = config('auth.anti_automation.limits.'.$category.'.decay_seconds');

        return is_numeric($decay) ? max(1, (int) $decay) : 60;
    }

    /**
     * Erzeugt die Antwort für eine überschrittene Grenze.
     *
     * @param  Request  $request  Eingehende Anfrage zur Bestimmung des Antwortformats.
     * @param  string  $key  Rate-Limiter-Schlüssel der Anfrage.
     * @param  int  $attempts  Konfigurierte Anzahl erlaubter Anfragen.
     * @return Response JSON- oder Textantwort mit Status 429.
     */
    private function tooManyRequestsResponse(Request $request, string $key, int $attempts): Response
    {
        $retryAfter = max(1, RateLimiter::availableIn($key));
        $message = __('auth.throttle', ['seconds' => $retryAfter]);
        $message = is_string($message) ? $message : 'Zu viele Anfragen.';

        $response = $request->expectsJson()
            ? response()->json(['message' => $message], Response::HTTP_TOO_MANY_REQUESTS)
            : response($message, Response::HTTP_TOO_MANY_REQUESTS);

        $response->headers->set('Retry-After', (string) $retryAfter);
        $this->addLimitHeaders($response, $key, $attempts);

        return $response;
    }

    /**
     * Ergänzt eine Antwort um die üblichen Rate-Limit-Header.
     *
     * @param  Response  $response  Antwort, deren Header ergänzt werden.
     * @param  string  $key  Rate-Limiter-Schlüssel der Anfrage.
     * @param  int  $attempts  Konfigurierte Anzahl erlaubter Anfragen.
     */
    private function addLimitHeaders(Response $response, string $key, int $attempts): void
    {
        $response->headers->set('X-RateLimit-Limit', (string) $attempts);
        $response->headers->set('X-RateLimit-Remaining', (string) RateLimiter::remaining($key, $attempts));
        $response->headers->set('X-RateLimit-Reset', (string) (time() + max(0, RateLimiter::availableIn($key))));
    }
}
