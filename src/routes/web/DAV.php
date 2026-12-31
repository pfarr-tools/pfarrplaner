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

use App\Http\Controllers\CalDAV\CalDavController;
use App\Http\Middleware\AuthenticateDavApiToken;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireSecurityOnboarding;
use App\Http\Middleware\RequireTwoFactorRecovery;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

$verbs = [
    'GET',
    'HEAD',
    'POST',
    'PUT',
    'PATCH',
    'DELETE',
    'PROPFIND',
    'PROPPATCH',
    'MKCOL',
    'COPY',
    'MOVE',
    'LOCK',
    'UNLOCK',
    'OPTIONS',
    'REPORT',
];

Router::$verbs = array_merge(Router::$verbs, $verbs);

$statelessMiddleware = [
    'auth',
    'csrf',
    PreventRequestForgery::class,
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    RequireTwoFactorRecovery::class,
    HandleInertiaRequests::class,
    RequireSecurityOnboarding::class,
];

Route::permanentRedirect('/.well-known/caldav', '/dav/')->withoutMiddleware($statelessMiddleware);

Route::any('/dav/{any?}', [CalDavController::class, 'handle'])
    ->middleware(AuthenticateDavApiToken::class)
    ->where('any', '.*')
    ->withoutMiddleware($statelessMiddleware)
    ->name('dav');
