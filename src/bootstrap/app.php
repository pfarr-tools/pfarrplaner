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

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\BlockDevHelperRoutes;
use App\Http\Middleware\ContentSecurityPolicyReportOnly;
use App\Http\Middleware\Cors;
use App\Http\Middleware\ForceDomain;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RequireSecurityOnboarding;
use App\Http\Middleware\RequireTwoFactorRecovery;
use App\Http\Middleware\TrustProxies;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

setlocale(LC_ALL, 'de_DE.utf8');

$integrationCommandPaths = array_values(array_filter(
    glob(__DIR__.'/../app/Integrations/*/Commands') ?: [],
    'is_dir'
));

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(commands: __DIR__.'/../routes/console.php')
    ->withCommands(array_merge([
        __DIR__.'/../app/Console/Commands',
    ], $integrationCommandPaths))
    ->withBindings([
        // Laravel 13 löst die CSRF-Middleware der Web-Gruppe über den
        // Framework-Klassennamen auf. Die Bindung sorgt dafür, dass dabei die
        // projektspezifische Klasse mit dem konfigurierten XSRF-Cookie-Namen
        // verwendet wird, ohne Routenausschlüsse oder withoutMiddleware zu
        // verändern.
        PreventRequestForgery::class => VerifyCsrfToken::class,
    ])
    ->withMiddleware(function (Middleware $middleware) {
        // Global middleware appended to every request
        $middleware->append([
            BlockDevHelperRoutes::class,
            ForceDomain::class,
            TrustProxies::class,
            ContentSecurityPolicyReportOnly::class,
        ]);

        // Zusätzliche CSRF-Ausnahmen zur $except-Liste der projektspezifischen Klasse.
        $middleware->validateCsrfTokens(except: [
            '/livechat/message/*',
            '/csp-report',
        ]);

        // Add Inertia to the web group
        $middleware->web(append: [
            HandleInertiaRequests::class,
            RequireTwoFactorRecovery::class,
            RequireSecurityOnboarding::class,
        ]);
        $middleware->api(append: [
            RequireTwoFactorRecovery::class,
            RequireSecurityOnboarding::class,
        ]);

        // Add Sanctum stateful handling to api group
        $middleware->api(prepend: [EnsureFrontendRequestsAreStateful::class]);

        // Custom extranet middleware group (Sanctum-authenticated API)
        $middleware->group('extranet', [
            EnsureFrontendRequestsAreStateful::class,
            'throttle:600,1',
            SubstituteBindings::class,
            'auth:sanctum',
            RequireTwoFactorRecovery::class,
            RequireSecurityOnboarding::class,
        ]);

        // Zustandslose Gruppen für die getrennte externe GraphQL- und OAuth-Schicht.
        $middleware->group('graphql', [
            SubstituteBindings::class,
        ]);
        $middleware->group('oauth', [
            SubstituteBindings::class,
        ]);

        // Middleware aliases
        $middleware->alias([
            'auth' => Authenticate::class,
            'can' => Authorize::class,
            'guest' => RedirectIfAuthenticated::class,
            'verified' => EnsureEmailIsVerified::class,
            'cors' => Cors::class,
            'csrf' => VerifyCsrfToken::class,
        ]);

        // Middleware execution priority
        $middleware->priority([
            StartSession::class,
            ShareErrorsFromSession::class,
            Authenticate::class,
            RequireTwoFactorRecovery::class,
            AuthenticateSession::class,
            SubstituteBindings::class,
            Authorize::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        Integration::handles($exceptions);
        $exceptions->dontReport([
            NotFoundHttpException::class,
            AuthenticationException::class,
            ValidationException::class,
        ]);
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation']);
    })
    ->create();
