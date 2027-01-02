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

return [
    'api_version' => '1.0.0',
    'schema_path' => base_path('graphql/schema-v1.graphql'),
    'published_schema_path' => base_path('graphql/published/schema-v1.graphql'),

    'limits' => [
        'max_query_depth' => (int) env('GRAPHQL_MAX_QUERY_DEPTH', 8),
        'max_query_complexity' => (int) env('GRAPHQL_MAX_QUERY_COMPLEXITY', 2500),
        'max_aliases' => (int) env('GRAPHQL_MAX_ALIASES', 40),
        'max_operations' => (int) env('GRAPHQL_MAX_OPERATIONS', 3),
        'max_payload_bytes' => (int) env('GRAPHQL_MAX_PAYLOAD_BYTES', 32768),
        'max_tokens' => (int) env('GRAPHQL_MAX_TOKENS', 8000),
        'max_errors' => (int) env('GRAPHQL_MAX_ERRORS', 10),
        'max_execution_seconds' => (float) env('GRAPHQL_MAX_EXECUTION_SECONDS', 10),
        'default_page_size' => 50,
        'max_page_size' => 100,
        'max_range_days' => 366,
        'max_cursor_offset' => 10000,
        'rate_limit_window_seconds' => (int) env('GRAPHQL_RATE_LIMIT_WINDOW_SECONDS', 60),
        'rate_limit_max_cost' => (int) env('GRAPHQL_RATE_LIMIT_MAX_COST', 10000),
        'rate_limit_unauthenticated_max' => (int) env('GRAPHQL_RATE_LIMIT_UNAUTHENTICATED_MAX', 60),
        'rate_limit_invalid_request_max' => (int) env('GRAPHQL_RATE_LIMIT_INVALID_REQUEST_MAX', 60),
    ],

    'introspection' => [
        'enabled' => env('GRAPHQL_INTROSPECTION_ENABLED', false),
    ],

    'downloads' => [
        'ttl_seconds' => (int) env('GRAPHQL_DOWNLOAD_TTL_SECONDS', 300),
        'require_https' => (static function (): bool {
            $value = env('GRAPHQL_DOWNLOAD_REQUIRE_HTTPS', true);
            if (is_bool($value)) {
                return $value;
            }

            return is_string($value) && in_array(strtolower(trim($value)), ['0', 'false', 'off', 'no'], true)
                ? false
                : true;
        })(),
        'bearer_only_allowed' => (static function (): bool {
            $value = env('GRAPHQL_DOWNLOAD_BEARER_ONLY_ALLOWED', false);
            if (is_bool($value)) {
                return $value;
            }

            return is_string($value) && in_array(strtolower(trim($value)), ['1', 'true', 'on', 'yes'], true);
        })(),
    ],
];
