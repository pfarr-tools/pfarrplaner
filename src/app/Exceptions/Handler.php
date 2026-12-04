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
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace App\Exceptions;

use App\Models\People\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Sentry\SentrySdk;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Zentrale Ausnahmebehandlung der Anwendung.
 *
 * Ergänzt Fehler um eine Referenz, protokolliert nicht unterdrückte Ausnahmen und gibt die
 * von Laravel erzeugte Antwort zurück. HTTP-419-Antworten werden zusätzlich mit Kontext
 * ohne Cookie-Werte in einen gesonderten Log-Kanal geschrieben.
 */
class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        NotFoundHttpException::class,
        AuthenticationException::class,
        ValidationException::class,
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void {}

    /**
     * Rendert eine Ausnahme und protokolliert sie mit einer stabilen Fehlerreferenz.
     *
     * Die Referenz wird aus der laufenden Sentry-Sitzung oder als Zufallswert erzeugt und im
     * Request abgelegt. Bei Status 419 wird zusätzlich ein Eintrag in den Kanal `csrf419`
     * geschrieben; ein Fehler beim Loggen darf das Rendern nicht verhindern.
     *
     * @param  Request  $request  Anfrage, die die Ausnahme ausgelöst hat.
     * @param  Throwable  $e  Zu rendernde Ausnahme.
     * @return Response Antwort mit dem Fehlerergebnis.
     */
    public function render($request, Throwable $e)
    {
        if (! $request->attributes->has('error_reference')) {
            $request->attributes->set('error_reference', (string) (SentrySdk::getCurrentHub()->getLastEventId() ?? Str::upper(Str::random(10))));
        }

        if (! $this->shouldntReport($e)) {
            Log::error('Unhandled exception rendered', [
                'error_reference' => $request->attributes->get('error_reference'),
                'exception' => $e,
            ]);
        }

        $response = parent::render($request, $e);

        // Danach: 419 zuverlässig loggen (egal wie es entstanden ist)
        try {
            if ((int) $response->getStatusCode() === 419) {
                $route = $request->route();
                $user = $request->user();
                $sessionCookie = config('session.cookie');

                Log::channel('csrf419')->warning('HTTP 419 rendered', [
                    'time' => now()->toIso8601String(),

                    // Request basics
                    'method' => $request->method(),
                    'full_url' => $request->fullUrl(),
                    'path' => $request->path(),

                    // Route info (falls vorhanden)
                    'route_name' => $route instanceof Route ? $route->getName() : null,
                    'route_uri' => $route instanceof Route ? $route->uri() : null,

                    // Exception context
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                    'is_token_mismatch' => $e instanceof TokenMismatchException,

                    // Client context
                    'user_id' => $user instanceof User ? $user->id : null,
                    'ip' => $request->ip(),
                    'user_agent' => (string) $request->userAgent(),
                    'referer' => $request->headers->get('referer'),
                    'origin' => $request->headers->get('origin'),

                    // Cookie/Header presence (keine Werte!)
                    'cookie_session_present' => is_string($sessionCookie) && $request->cookies->has($sessionCookie),
                    'cookie_xsrf_present' => $request->cookies->has('XSRF-TOKEN'),
                    'xsrf_header_present' => $request->headers->has('X-XSRF-TOKEN') || $request->headers->has('X-CSRF-TOKEN'),

                    // HTTPS/Proxy hints
                    'is_secure' => $request->isSecure(),
                    'scheme' => $request->getScheme(),
                    'forwarded_proto' => $request->headers->get('x-forwarded-proto'),
                    'forwarded_for' => $request->headers->get('x-forwarded-for'),

                    // Inertia/JSON hints
                    'expects_json' => $request->expectsJson(),
                    'is_inertia' => $request->headers->has('X-Inertia'),
                ]);
            }
        } catch (Throwable $logError) {
            // Logging darf nie das Rendern kaputtmachen
            Log::error('Failed to write csrf419 log in Handler::render', [
                'logger_error' => get_class($logError).': '.$logError->getMessage(),
            ]);
        }

        return $response;
    }
}
