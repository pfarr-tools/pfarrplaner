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

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as Middleware;

/**
 * Prüft, dass Anfragen nur an die konfigurierte Applikationsdomain gerichtet sind.
 *
 * Die Middleware überschreibt handle() vollständig; die veraltete Laravel-
 * Basisklasse VerifyCsrfToken wurde durch PreventRequestForgery ersetzt.
 */
class ForceDomain extends Middleware
{
    /**
     * Return a 403 error, if the domain does not match the configured app domain
     */
    public function handle($request, Closure $next)
    {
        if (app()->environment(['local', 'testing', 'dusk'])) {
            return $next($request);
        }
        $appUrl = config('app.url');
        $host = parse_url(is_string($appUrl) ? $appUrl : '', PHP_URL_HOST);
        if (! is_string($host) || $host === '127.0.0.1') {
            abort(403);
        }
        $requestHost = $request->server->getHeaders()['HOST'] ?? '';
        if (! is_string($requestHost) || $host !== $requestHost) {
            abort(403);
        }

        return $next($request);
    }
}
