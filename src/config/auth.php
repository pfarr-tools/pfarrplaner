<?php

use App\Models\People\User;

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

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option controls the default authentication "guard" and password
    | reset options for your application. You may change these defaults
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => 'web',
        'passwords' => 'users',
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | here which uses session storage and the Eloquent user provider.
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | Supported: "session", "token"
    |
    */

    'guards' => [
        'api' => [
            'driver' => 'legacy-api-token',
            'provider' => 'users',
        ],
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Anti-Automation Limits
    |--------------------------------------------------------------------------
    |
    | Zusätzliche, konfigurierbare Ratenlimits für sicherheitsrelevante
    | Endpunkte. Die Werte werden von der Middleware
    | App\Http\Middleware\ThrottleSensitiveEndpoints zur Laufzeit gelesen.
    | Enge Limits einzelner Routen (Anmeldung, Passkeys, CSP-Report) bleiben
    | davon unberührt; diese Werte wirken zusätzlich und greifen nur für die
    | hier aufgeführten Kategorien. Ein Wert unter 1 deaktiviert die Kategorie.
    |
    */

    'anti_automation' => [
        'enabled' => env('ANTI_AUTOMATION_ENABLED', true),
        'limits' => [
            'login' => [
                'attempts' => (int) env('LOGIN_RATE_LIMIT', 60),
                'decay_seconds' => 60,
            ],
            'offering' => [
                'attempts' => (int) env('OFFERING_RATE_LIMIT', 60),
                'decay_seconds' => 60,
            ],
            'registration' => [
                'attempts' => (int) env('REGISTRATION_RATE_LIMIT', 60),
                'decay_seconds' => 60,
            ],
            'api_read' => [
                'attempts' => (int) env('API_READ_RATE_LIMIT', 600),
                'decay_seconds' => 60,
            ],
            'api_write' => [
                'attempts' => (int) env('API_WRITE_RATE_LIMIT', 120),
                'decay_seconds' => 60,
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rotation des Legacy-API-Tokens
    |--------------------------------------------------------------------------
    |
    | Beim ersten Bearer-Header-Login mit einem Legacy-`api_token` wird ein
    | persönliches Sanctum-Token ausgestellt und im Antwort-Header
    | `X-Rotated-Api-Token` einmalig im Klartext geliefert. Der alte Wert bleibt
    | während der Gnadenfrist gültig und wird danach abgelehnt. Der Name des
    | rotierten Tokens entspricht dem der manuellen Rotation im Tokenbereich.
    |
    */

    'api_token_rotation' => [
        'enabled' => env('API_TOKEN_ROTATION_ENABLED', true),
        'grace_minutes' => (int) env('API_TOKEN_ROTATION_GRACE_MINUTES', 10080),
        'header' => 'X-Rotated-Api-Token',
        'token_name' => 'API-Token',
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication drivers have a user provider. This defines how the
    | users are actually retrieved out of your database or other storage
    | mechanisms used by this application to persist your user's data.
    |
    | If you have multiple user tables or models you may configure multiple
    | sources which represent each model / table. These sources may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [

        'users' => [
            'driver' => 'eloquent',
            'model' => User::class,
            // 'driver' => 'auth0'
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | You may specify multiple password reset configurations if you have more
    | than one user table or model in the application and you want to have
    | separate password reset settings based on the specific user types.
    |
    | The expire time is the number of minutes that the reset token should be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_resets',
            'expire' => 60,
        ],
    ],

];
