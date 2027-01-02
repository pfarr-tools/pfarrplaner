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

namespace App\GraphQL;

use GraphQL\Error\Error;
use GraphQL\Language\SourceLocation;
use Throwable;

/**
 * Formatiert GraphQL-Fehler stabil, ohne interne Exception-Texte oder Traces offenzulegen.
 */
final class GraphqlErrorFormatter
{
    /**
     * Erzeugt die sichere Fehlerstruktur für einen GraphQL-Fehler.
     *
     * @param  Throwable  $error  Aufgetretener Fehler.
     * @return array<string, mixed>
     */
    public static function format(Throwable $error): array
    {
        if (! $error instanceof Error) {
            $previous = $error;
            if ($previous instanceof GraphqlError) {
                return [
                    'message' => $previous->getMessage(),
                    'extensions' => $previous->getExtensions(),
                ];
            }

            return [
                'message' => 'Interner Serverfehler.',
                'extensions' => ['code' => GraphqlError::CODE_INTERNAL_ERROR],
            ];
        }

        $formatted = ['message' => $error->getMessage()];
        $locations = array_map(
            static fn (SourceLocation $location): array => $location->toSerializableArray(),
            $error->getLocations(),
        );
        if ($locations !== []) {
            $formatted['locations'] = $locations;
        }
        if ($error->path !== null && $error->path !== []) {
            $formatted['path'] = $error->path;
        }
        $previous = $error->getPrevious();
        $existing = $error->getExtensions();
        if ($previous instanceof GraphqlError) {
            $formatted['message'] = $previous->getMessage();
            $formatted['extensions'] = $previous->getExtensions();

            return $formatted;
        }
        if (is_array($existing) && isset($existing['code']) && is_string($existing['code'])) {
            $formatted['extensions'] = $existing;

            return $formatted;
        }
        if ($previous === null) {
            $formatted['extensions'] = ['code' => self::validationCode($error->getMessage())];

            return $formatted;
        }

        return [
            'message' => 'Interner Serverfehler.',
            'extensions' => ['code' => GraphqlError::CODE_INTERNAL_ERROR],
        ];
    }

    /**
     * Ordnet Validierungs- und Parsingmeldungen stabile Fehlercodes zu.
     */
    private static function validationCode(string $message): string
    {
        if (str_contains($message, 'Max query depth')) {
            return 'QUERY_DEPTH_EXCEEDED';
        }
        if (str_contains($message, 'maxQueryComplexity') || str_contains(strtolower($message), 'complexity')) {
            return 'QUERY_COMPLEXITY_EXCEEDED';
        }
        if (str_contains(strtolower($message), 'introspection')) {
            return 'INTROSPECTION_DISABLED';
        }
        if (str_starts_with($message, 'Syntax Error')) {
            return 'GRAPHQL_PARSE_FAILED';
        }

        return 'GRAPHQL_VALIDATION_FAILED';
    }
}
