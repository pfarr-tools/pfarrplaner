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
use App\Calendar\Contracts\CalendarAccessEvaluator;
use App\Calendar\Contracts\SchoolHolidayProvider;
use App\Calendar\Services\CalendarAccessService;
use App\Calendar\Services\LocalSchoolHolidayProvider;
use App\Exceptions\Handler;
use App\GraphQL\Auth\GraphqlScope;
use App\Http\Responses\Auth\PasskeyLoginResponse;
use App\Models\People\User;
use App\Seating\SeatingValidators;
use App\Services\QueryLogService;
use App\Support\MorphMap;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Http\Request;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;
use Laravel\Passkeys\Passkeys;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Laravel\Telescope\TelescopeServiceProvider;
use Spatie\Permission\PermissionRegistrar;

/**
 * Class AppServiceProvider
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        if ($this->app->environment(['local', 'testing'])) {
            Model::shouldBeStrict();
        }

        MorphMap::register();

        Sanctum::$accessTokenAuthenticationCallback = static function (mixed $accessToken, bool $isValid): bool {
            if (! $isValid) {
                return false;
            }
            if (! $accessToken instanceof PersonalAccessToken) {
                return true;
            }
            $abilities = $accessToken->abilities;
            if (GraphqlScope::containsReadScope($abilities)) {
                return false;
            }

            return ! (is_array($abilities) && in_array('calendar:feed', $abilities, true));
        };

        Passkeys::useUserModel(User::class);
        $this->app->singleton(PasskeyLoginResponseContract::class, PasskeyLoginResponse::class);
        RateLimiter::for('passkey-login', static fn (Request $request): Limit => Limit::perMinute(6)->by('passkey-login|'.($request->ip() ?? ''))
        );
        RateLimiter::for('login-link', static fn (Request $request): Limit => Limit::perMinute(10)->by('login-link|'.($request->ip() ?? ''))
        );
        RateLimiter::for('manual-login-link', static function (Request $request): Limit {
            /** @var string|int|null $identifier */
            $identifier = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(6)->by('manual-login-link|'.($identifier ?? ''));
        });

        /** @var string $locale */
        $locale = config('app.locale');
        App::setLocale($locale);
        Carbon::setLocale($locale);

        Factory::guessFactoryNamesUsing([self::class, 'guessFactoryName']);

        Blade::withoutComponentTags();
        Blade::aliasComponent('partials.form.tabheader', 'tabheader');
        Blade::aliasComponent('partials.form.tabheaders', 'tabheaders');
        Blade::aliasComponent('partials.form.tabs', 'tabs');
        Blade::aliasComponent('partials.form.tab', 'tab');
        Blade::include('partials.form.input', 'input');
        Blade::include('partials.form.file', 'upload');
        Blade::include('partials.form.datetimepicker', 'datetimepicker');
        Blade::include('partials.form.hidden', 'hidden');
        Blade::include('partials.form.textarea', 'textarea');
        Blade::include('partials.form.select', 'select');
        Blade::include('partials.form.selectize', 'selectize');
        Blade::include('partials.form.cityselect', 'cityselect');
        Blade::include('partials.form.locationselect', 'locationselect');
        Blade::include('partials.form.peopleselect', 'peopleselect');
        Blade::include('partials.form.checkbox', 'checkbox');
        Blade::include('partials.form.radiogroup', 'radiogroup');
        Blade::include('partials.string.badges', 'badges');

        Validator::extend('phone_number', static fn (mixed $a, mixed $v): bool => is_string($v)
            && (bool) preg_match('/^([0-9s(+][0-9\.-\/ ()]{7,})$/i', $v));
        Validator::extend('zip', static fn (mixed $a, mixed $v): bool => is_string($v)
            && (bool) preg_match('/^([0]{1}[1-9]{1}|[1-9]{1}[0-9]{1})[0-9]{3}$/i', $v));
        $hasher = app(Hasher::class);
        Validator::extend('hash', static function (mixed $a, mixed $v, mixed $p) use ($hasher): bool {
            if (! is_string($v) || ! is_array($p) || ! isset($p[0]) || ! is_string($p[0])) {
                return false;
            }

            try {
                return $hasher->check($v, $p[0]);
            } catch (\RuntimeException) {
                return false;
            }
        });
        Validator::extend('not_hash', static function (mixed $a, mixed $v, mixed $p) use ($hasher): bool {
            if (! is_string($v) || ! is_array($p) || ! isset($p[0]) || ! is_string($p[0])) {
                return true;
            }

            try {
                return ! $hasher->check($v, $p[0]);
            } catch (\RuntimeException) {
                return true;
            }
        });

        SeatingValidators::register();

        QueryLogService::register();

        Event::listen(MigrationsEnded::class, function (): void {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        });

        Inertia::setRootView('inertia-app');

        /**
         * Pass array or string of key column names to remove
         */
        Collection::macro('removeCols', function (mixed $except) {
            /** @var array<int, int|string> $columns Spaltennamen, die entfernt werden sollen. */
            $columns = array_values(array_filter(
                is_array($except) ? $except : [$except],
                static fn (mixed $value): bool => is_int($value) || is_string($value)
            ));

            // Single Dimensional arrays
            if (! is_array($this->first()) && ! is_object($this->first())) {
                return $this->except($columns);
            }

            // Multi Dimensional arrays
            $out = $this->map(function (mixed $item) use ($columns) {
                if (! is_array($item)) {
                    return $item;
                }

                return Arr::except($item, $columns);
            });

            return collect($out);
        });

        $tmpPath = storage_path('app/tmp');

        if (! is_dir($tmpPath)) {
            mkdir($tmpPath, 0755, true);
        }

        Str::macro('choice', function (int $count, string $singular, string $plural) {
            return $count === 1 ? $singular : $plural;
        });
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        Passkeys::ignoreRoutes();

        $this->app->singleton(
            ExceptionHandler::class,
            Handler::class
        );

        $this->app->alias('mail.manager', MailManager::class);

        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(
            SchoolHolidayProvider::class,
            LocalSchoolHolidayProvider::class,
        );
        $this->app->singleton(
            CalendarAccessEvaluator::class,
            CalendarAccessService::class,
        );

        // DEV dependencies:
        if ($this->app->environment('local')) {
            if (class_exists(TelescopeServiceProvider::class)) {
                $this->app->register(TelescopeServiceProvider::class);
            }
        }
    }

    /**
     * Resolve the factory class name for a model class.
     *
     * @param  class-string<Model>  $modelName  Model class name.
     * @return class-string<Factory<Model>> Factory class name.
     */
    public static function guessFactoryName(string $modelName): string
    {
        $factoryClass = Str::replace('App\\Models\\', 'Database\\Factories\\', $modelName).'Factory';

        /** @var class-string<Factory<Model>> $factoryClass */
        return $factoryClass;
    }
}
