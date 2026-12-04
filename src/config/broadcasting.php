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

/**
 * Browserseitige TLS-Nutzung für die Soketi-Verbindung.
 *
 * Der Server sendet Broadcasts intern weiterhin über PUSHER_HOST/PUSHER_PORT
 * und PUSHER_SCHEME. Der Browser erreicht Soketi in Produktion und bei HTTPS
 * ausschließlich über den TLS-Endpunkt des Caddy, daher stehen Port und Schema
 * für den Browser getrennt zur Verfügung.
 *
 * @var bool $browserUsesTls Ob der Browser die Verbindung über TLS aufbaut.
 */
$browserUsesTls = env('APP_ENV') === 'production'
    || parse_url((string) env('APP_URL', ''), PHP_URL_SCHEME) === 'https';

return [

    /*
    |--------------------------------------------------------------------------
    | Default Broadcaster
    |--------------------------------------------------------------------------
    |
    | This option controls the default broadcaster that will be used by the
    | framework when an event needs to be broadcast. You may set this to
    | any of the connections defined in the "connections" array below.
    |
    | Supported: "pusher", "redis", "log", "null"
    |
    */

    'default' => env('BROADCAST_DRIVER', 'null'),

    /*
    |--------------------------------------------------------------------------
    | Browser Scheme
    |--------------------------------------------------------------------------
    |
    | Schema für window.Laravel.realtime. Abweichend von den Serveroptionen
    | erzwingt die Produktion wss, damit der WebSocket-Handshake nicht über
    | eine unsichere Verbindung läuft.
    |
    */

    'scheme' => $browserUsesTls ? 'https' : env('PUSHER_SCHEME', 'http'),

    /*
    |--------------------------------------------------------------------------
    | Broadcast Connections
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the broadcast connections that will be used
    | to broadcast events to other systems or over websockets. Samples of
    | each available type of connection are provided inside this array.
    |
    */

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER'),
                'encrypted' => true,
                'host' => env('PUSHER_HOST'),
                'port' => env('PUSHER_PORT', 443),
                // Browserport: über HTTPS immer der gemeinsame TLS-Endpunkt.
                'client_port' => $browserUsesTls
                    ? (int) env('PUSHER_CLIENT_PORT', 443)
                    : (int) env('SOKETI_PORT', env('PUSHER_PORT', 443)),
                'scheme' => env('PUSHER_SCHEME', 'https'),
                'useTLS' => env('PUSHER_SCHEME', 'https') === 'https',
            ],
        ],

        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
