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

use App\Http\CORS;

/*
 * Erlaubte Browser-Origins für CORS.
 *
 * Die Liste kommt ausschließlich aus der Umgebung. Ohne explizite Angabe gilt
 * die Origin aus APP_URL. Ein Wildcard wird in dieser Konfiguration nicht
 * akzeptiert; öffentliche Embed-Routen erlauben gezielt die im Link angegebene
 * Origin, wenn sie mit dem Browser-Origin-Header übereinstimmt.
 */

$configuredOrigins = env('CORS_ALLOWED_ORIGINS', '');
$origins = [];

if (is_string($configuredOrigins)) {
    foreach (explode(',', $configuredOrigins) as $configuredOrigin) {
        $normalized = CORS::normalizeOrigin(trim($configuredOrigin));
        if ($normalized !== null) {
            $origins[] = $normalized;
        }
    }
}

if ($origins === []) {
    $appOrigin = CORS::normalizeOrigin((string) env('APP_URL', 'http://localhost'));
    if ($appOrigin !== null) {
        $origins[] = $appOrigin;
    }
}

return [
    'allowed_origins' => array_values(array_unique($origins)),
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    'allowed_headers' => [
        'Content-Type',
        'Authorization',
        'X-Requested-With',
        'X-CSRF-TOKEN',
        'X-XSRF-TOKEN',
    ],
    'allow_credentials' => false,
];
