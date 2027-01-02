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

use App\Http\Controllers\OAuth\OAuthAuthorizeController;
use App\Http\Controllers\OAuth\OAuthClientController;

Route::get('/oauth/authorize', [OAuthAuthorizeController::class, 'show'])
    ->middleware('auth')
    ->name('oauth.authorize');
Route::post('/oauth/authorize', [OAuthAuthorizeController::class, 'approve'])
    ->middleware('auth')
    ->name('oauth.authorize.approve');

Route::get('/user/integrations', [OAuthClientController::class, 'index'])
    ->middleware('auth')
    ->name('oauth.clients.index');
Route::post('/user/integrations/clients', [OAuthClientController::class, 'store'])
    ->middleware('auth')
    ->name('oauth.clients.store');
Route::post('/user/integrations/clients/{oauthClient}/rotate-secret', [OAuthClientController::class, 'rotateSecret'])
    ->middleware('auth')
    ->name('oauth.clients.rotate-secret');
Route::delete('/user/integrations/clients/{oauthClient}', [OAuthClientController::class, 'destroy'])
    ->middleware('auth')
    ->name('oauth.clients.destroy');
Route::delete('/user/integrations/grants/{accessToken}', [OAuthClientController::class, 'revokeGrant'])
    ->middleware('auth')
    ->name('oauth.clients.revoke-grant');
