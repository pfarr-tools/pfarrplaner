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

use App\Facades\Settings;
use App\Http\Resources\UserResource;
use App\Services\InterstitialService;
use App\Services\PackageService;
use App\UI\MenuBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Session;
use Inertia\Middleware;

/**
 * Inertia-Middleware für gemeinsame Props und kontextbezogene Hilfe.
 *
 * Stellt neben Versions- und Flash-Nachrichten den angemeldeten Benutzer, das
 * Menü, Einstellungen, Hinweismeldungen und die zur aktuellen Route passende
 * Handbuchseite bereit. Teure Werte werden als Closure übergeben, damit
 * Inertia sie erst bei Bedarf auswertet. Die Session wird einmalig außerhalb
 * der Closures aufgelöst, da Request::session() ohne gebundene Session eine
 * Ausnahme wirft.
 */
class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     *
     * @return string|null
     */
    public function version(Request $request)
    {
        return parent::version($request);
    }

    /**
     * Defines the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request)
    {
        /** @var array{version: string} $packageConfig */
        $packageConfig = json_decode((string) file_get_contents(base_path('package.json')), true);
        $version = $packageConfig['version'];

        // Resolve the session once outside the lazy closures: Request::session()
        // throws when no session is bound and checked exceptions do not belong
        // in callables handed to Inertia.
        $session = $request->session();

        $data = array_merge(parent::share($request), [
            'appName' => config('app.name'),
            'appProvider' => config('app.provider'),
            'csrfToken' => csrf_token(),
            'flash' => [
                'message' => fn () => $session->get('message'),
                'status' => fn () => $session->get('status'),
                'type' => fn () => $session->get('type'),
                'success' => fn () => $session->get('success'),
                'info' => fn () => $session->get('info'),
                'warning' => fn () => $session->get('warning'),
                'error' => fn () => $session->get('error'),
            ],
            'dev' => (bool) config('app.dev'),
            'demo' => config('app.demo_mode'),
            'package' => fn () => PackageService::info(),
            'route' => fn () => Route::currentRouteName(),
            'currentRoute' => fn () => Route::currentRouteName(),
            'helpPage' => fn () => $this->resolveHelpPage(Route::currentRouteName()),
            'manualBaseUrl' => config('app.manual_url'),
            'version' => $version,
            'pixabayEnabled' => filled(config('pixabay.api_key')),
            'activeTab' => request()->input('tab', 'home'),
            'labels' => fn () => config('labels'),
            'bible' => fn () => [
                'versions' => array_keys(Arr::wrap(config('bible.versions', []))),
            ],
        ]);

        if (($user = Auth::user()) !== null) {
            $data = array_merge($data, [
                'currentUser' => fn () => $request->user() !== null
                    ? new UserResource($request->user())
                    : null,
                'sessionId' => fn () => $session->getId(),
                'menu' => fn () => MenuBuilder::sidebar(),
                'settings' => fn () => Settings::all($user),
                'interstitials' => fn () => app(InterstitialService::class)->forUser($user),
                'adminUserSwitchBack' => Session::has('adminUserSwitchBack'),
                'appName' => config('app.name'),
            ]);
        }

        return $data;
    }

    /**
     * @param  string|null  $routeName  Current Laravel route name
     * @return string Chapter slug for the manual help page
     */
    private function resolveHelpPage(?string $routeName): string
    {
        if ($routeName === null || $routeName === '') {
            return 'benutzerhandbuch';
        }
        /** @var array<string, mixed> $manualConfig */
        $manualConfig = config('manual', []);
        foreach ($manualConfig as $chapter => $prefixes) {
            if (! is_array($prefixes)) {
                continue;
            }

            $manual = 'benutzerhandbuch';
            if (isset($prefixes['prefixes'])) {
                /** @var string $manual */
                $manual = $prefixes['manual'] ?? $manual;
                $prefixes = $prefixes['prefixes'];
            }

            if (! is_array($prefixes)) {
                continue;
            }

            foreach ($prefixes as $prefix) {
                if (is_array($prefix)) {
                    return 'benutzerhandbuch';
                }
                /** @var string $prefix */
                if (str_starts_with($routeName, $prefix) || $routeName === $prefix) {
                    return trim($manual.'/'.$chapter, '/');
                }
            }
        }

        return 'benutzerhandbuch';
    }
}
