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

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

use App\Http\Controllers\CspReportController;
use App\Http\Controllers\ErrorFeedbackController;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

Route::match(['GET', 'POST'], '/csrf-cookie', fn () => response()->noContent());

Route::post('/csp-report', CspReportController::class)
    ->middleware('throttle:30,1')
    ->name('security.csp-report');

Route::post('/error-feedback', [ErrorFeedbackController::class, 'store'])
    ->middleware('throttle:5,10')
    ->name('errors.feedback');

Route::get('/__test/500', function (Request $request) {
    if (! app()->environment(['local', 'testing'])) {
        return response()->view('errors.404', [], 404);
    }

    $request->attributes->set('error_reference', str_repeat('a', 32));

    return response()->view('errors.500', [], 500);
})->name('errors.test');

if (! function_exists('debugGlitchTipError')) {
    /**
     * Liefert die 404-Seite außerhalb der Entwicklungsumgebung.
     *
     * @return mixed Antwort der Anwendung.
     */
    function debugGlitchTipError(): mixed
    {
        if (! app()->environment(['local', 'testing'])) {
            return response()->view('errors.404', [], 404);
        }

        return throwTestGlitchTipError();
    }
}

Route::get('/debug-glitchtip', fn () => debugGlitchTipError())->name('errors.debug-glitchtip');

if (! function_exists('throwTestGlitchTipError')) {
    /**
     * Erzeugt einen Testfehler für die GlitchTip-Überwachung.
     *
     * @throws Exception Immer, damit der Fehler als Ereignis gemeldet wird.
     */
    function throwTestGlitchTipError(): never
    {
        throw new Exception('Test GlitchTip error!');
    }
}

if (! function_exists('routeNames')) {
    /**
     * Erzeugt die Standard-Routennamen für ein Modell.
     *
     * @param  string  $model  Modellname als Routenpräfix
     * @return array<string, string> Routennamen, indiziert nach HTTP-Verb
     */
    function routeNames(string $model): array
    {
        $routes = [];
        foreach (['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'] as $verb) {
            $routes[$verb] = "{$model}.{$verb}";
        }

        return $routes;
    }
}

// auto-register model routes
foreach (File::allFiles(app_path('Models')) as $file) {
    if (($file->getExtension() == 'php') && (! Str::contains($file->getPathname(), 'Abstract'))) {
        $className = substr('App\\Models\\'.Str::replace('/', '\\', $file->getRelativePathname()), 0, -4);
        if (method_exists($className, 'registerRoutes')) {
            $className::registerRoutes();
        }
    }
}

// import individual route files
foreach (glob(base_path('routes/web/*.php')) ?: [] as $file) {
    Route::group([], $file);
}

// admin routes
Route::prefix('admin')->group(function () {
    foreach (glob(base_path('routes/web/admin/*.php')) ?: [] as $file) {
        Route::group([], $file);
    }
});
