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

/*
 * Globale Browser-Schutzheader und Methodenregeln.
 *
 * Die Werte werden von der globalen Middleware auf jede Antwort angewendet.
 * HSTS wird nur auf HTTPS-Antworten gesetzt und bleibt dadurch in lokaler
 * HTTP-Entwicklung wirkungslos.
 */

return [
    'referrer_policy' => env('REFERRER_POLICY', 'strict-origin-when-cross-origin'),
    'block_trace_methods' => filter_var(env('BLOCK_TRACE_METHODS', true), FILTER_VALIDATE_BOOLEAN),
    'hsts' => [
        'enabled' => filter_var(env('HSTS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'max_age' => env('HSTS_MAX_AGE', 31536000),
        'include_subdomains' => filter_var(env('HSTS_INCLUDE_SUBDOMAINS', true), FILTER_VALIDATE_BOOLEAN),
        'preload' => filter_var(env('HSTS_PRELOAD', false), FILTER_VALIDATE_BOOLEAN),
    ],
];
