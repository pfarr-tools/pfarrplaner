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

namespace App\GraphQL\Auth;

/**
 * Ausschließlich lesende Scopes der externen GraphQL-API.
 *
 * Schreibende Scopes oder Wildcard-Berechtigungen sind bewusst nicht vorgesehen.
 */
enum GraphqlScope: string
{
    case CALENDARS_READ = 'calendars:read';
    case SERVICES_READ = 'services:read';
    case PLACES_READ = 'places:read';
    case ORGANIZATIONS_READ = 'organizations:read';
    case DOCUMENTS_READ = 'documents:read';

    /**
     * Liefert die verständliche Beschreibung eines Lesescopes.
     */
    public function description(): string
    {
        return match ($this) {
            self::CALENDARS_READ => 'Kalendereinträge und gespeicherte Serienvorkommen lesen',
            self::SERVICES_READ => 'Gottesdienste und Mitwirkende lesen',
            self::PLACES_READ => 'Freigegebene Ortsangaben lesen',
            self::ORGANIZATIONS_READ => 'Freigegebene Organisationen lesen',
            self::DOCUMENTS_READ => 'Dokumentmetadaten und kurzlebige Downloadlinks lesen',
        };
    }

    /**
     * Liefert alle zulässigen Scope-Werte.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $scope): string => $scope->value,
            self::cases(),
        );
    }

    /**
     * Liefert die Zuordnung von Scope-Wert zu Beschreibung.
     *
     * @return array<string, string>
     */
    public static function descriptions(): array
    {
        $result = [];
        foreach (self::cases() as $scope) {
            $result[$scope->value] = $scope->description();
        }

        return $result;
    }

    /**
     * Bildet gespeicherte Scope-Zeichenketten auf bekannte Lesescopes ab.
     *
     * Unbekannte, schreibende oder Wildcard-Werte werden verworfen.
     *
     * @param  iterable<mixed>  $values  Gespeicherte Scope-Werte.
     * @return list<self>
     */
    public static function knownScopes(iterable $values): array
    {
        $scopes = [];
        foreach ($values as $value) {
            if (! is_string($value)) {
                continue;
            }
            $scope = self::tryFrom($value);
            if ($scope instanceof self) {
                $scopes[$scope->value] = $scope;
            }
        }

        return array_values($scopes);
    }

    /**
     * Prüft, ob eine Liste ausschließlich bekannte Lesescopes enthält.
     *
     * @param  list<string>  $values  Zu prüfende Scope-Werte.
     */
    public static function allAreKnown(array $values): bool
    {
        if ($values === []) {
            return false;
        }
        foreach ($values as $value) {
            if (self::tryFrom($value) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Prüft, ob gespeicherte Token-Fähigkeiten mindestens einen GraphQL-Lesescope enthalten.
     *
     * Solche Tokens sind ausschließlich für die externe GraphQL-API bestimmt und
     * dürfen auf bestehenden API-, Extranet-, CalDAV- oder ICS-Pfaden nicht als
     * allgemeine Zugangsdaten wirken.
     *
     * @param  mixed  $abilities  Gespeicherte Sanctum-Fähigkeiten.
     */
    public static function containsReadScope(mixed $abilities): bool
    {
        if (! is_array($abilities)) {
            return false;
        }
        foreach ($abilities as $ability) {
            if (is_string($ability) && self::tryFrom($ability) !== null) {
                return true;
            }
        }

        return false;
    }
}
