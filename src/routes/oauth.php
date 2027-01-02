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

use App\Http\Controllers\OAuth\OAuthTokenController;

Route::post('/token', [OAuthTokenController::class, 'token'])
    ->middleware('throttle:60,1')
    ->name('oauth.token');
Route::post('/revoke', [OAuthTokenController::class, 'revoke'])
    ->middleware('throttle:60,1')
    ->name('oauth.revoke');
Route::post('/introspect', [OAuthTokenController::class, 'introspect'])
    ->middleware('throttle:60,1')
    ->name('oauth.introspect');
