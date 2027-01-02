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

use App\Http\Controllers\GraphQL\GraphqlController;
use App\Http\Controllers\GraphQL\GraphqlDownloadController;
use App\Http\Middleware\GraphQL\AuthenticateGraphqlToken;

Route::post('/', [GraphqlController::class, 'query'])
    ->middleware(AuthenticateGraphqlToken::class)
    ->name('graphql.v1');
Route::match(['GET', 'HEAD', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], '/', [GraphqlController::class, 'query'])
    ->middleware(AuthenticateGraphqlToken::class)
    ->name('graphql.v1.method-not-allowed');
Route::get('/downloads/{token}', [GraphqlDownloadController::class, 'download'])
    ->where('token', '[A-Za-z0-9._%-]+')
    ->name('graphql.download');
