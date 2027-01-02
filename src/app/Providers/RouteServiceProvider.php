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

namespace App\Providers;

use App\Architecture\ModuleRegistry;
use App\Models\People\User;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Class RouteServiceProvider
 */
class RouteServiceProvider extends ServiceProvider
{
    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        //

        parent::boot();
        Route::model('user', User::class);

    }

    /**
     * Define the routes for the application.
     *
     * @return void
     */
    public function map()
    {
        $this->mapExtranetRoutes();
        $this->mapApiRoutes();
        $this->mapGraphqlRoutes();
        $this->mapOAuthRoutes();
        $this->mapWebRoutes();
    }

    /**
     * Registriert die getrennte, stateless externe GraphQL-v1-Schnittstelle.
     */
    protected function mapGraphqlRoutes(): void
    {
        Route::prefix('api/graphql/v1')
            ->middleware('graphql')
            ->group(base_path('routes/graphql.php'));
    }

    /**
     * Registriert die stateless OAuth-2.0-Endpunkte.
     */
    protected function mapOAuthRoutes(): void
    {
        Route::prefix('oauth')
            ->middleware('oauth')
            ->group(base_path('routes/oauth.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     *
     * @return void
     */
    protected function mapApiRoutes()
    {
        Route::middleware('api')->group(function (): void {
            app(ModuleRegistry::class)->registerApiRoutes();
        });

        Route::prefix('api')
            ->middleware('api')
            ->group(base_path('routes/api.php'));
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     *
     * @return void
     */
    protected function mapWebRoutes()
    {
        Route::middleware('web')
            ->group(base_path('routes/web.php'));
    }

    /**
     * Define the extranet routes for the application.
     */
    protected function mapExtranetRoutes(): void
    {
        Route::prefix('extranet')
            ->middleware('extranet')
            ->group(base_path('routes/extranet.php'));
    }
}
