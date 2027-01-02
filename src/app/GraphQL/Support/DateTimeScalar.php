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

namespace App\GraphQL\Support;

use App\GraphQL\GraphqlError;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;
use Throwable;

/**
 * GraphQL-Scalar für ISO-8601-Zeitpunkte, Ein- und Ausgabe in UTC.
 */
final class DateTimeScalar extends ScalarType
{
    /**
     * Erzeugt den DateTime-Scalar mit fester Beschreibung.
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'DateTime',
            'description' => "ISO-8601-Zeitpunkt in UTC mit dem Suffix Z, zum Beispiel 2026-06-14T08:30:00Z.\nAusgaben werden immer in UTC serialisiert.",
        ]);
    }

    /**
     * Serialisiert einen Zeitpunkt als UTC-Zeitstempel mit Z-Suffix.
     *
     * @param  mixed  $value  Interner Zeitpunkt.
     */
    public function serialize(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc()->format('Y-m-d\TH:i:s\Z');
        }
        if (is_string($value) && $value !== '') {
            try {
                return CarbonImmutable::parse($value)->utc()->format('Y-m-d\TH:i:s\Z');
            } catch (Throwable $exception) {
                throw GraphqlError::invalidArgument('DateTime konnte nicht serialisiert werden.', $exception);
            }
        }
        throw GraphqlError::invalidArgument('DateTime konnte nicht serialisiert werden.');
    }

    /**
     * Parst einen ISO-8601-Zeitpunkt aus einer Variable.
     *
     * @param  mixed  $value  Eingabewert.
     */
    public function parseValue(mixed $value): CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            throw GraphqlError::invalidArgument('DateTime erwartet eine ISO-8601-Zeichenkette.');
        }

        return $this->parseDateTime($value);
    }

    /**
     * Parst einen ISO-8601-Zeitpunkt aus einem Literal.
     *
     * @param  Node  $valueNode  Literal-Knoten.
     * @param  array<string, mixed>|null  $variables  Variablenwerte.
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): CarbonImmutable
    {
        if (! $valueNode instanceof StringValueNode) {
            throw GraphqlError::invalidArgument('DateTime erwartet ein Zeichenketten-Literal.');
        }

        return $this->parseDateTime($valueNode->value);
    }

    /**
     * Validiert und normalisiert einen ISO-8601-Zeitpunkt nach UTC.
     */
    private function parseDateTime(string $value): CarbonImmutable
    {
        if (preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/', trim($value)) !== 1) {
            throw GraphqlError::invalidArgument('DateTime benötigt eine explizite Zeitzone (UTC oder Offset).');
        }
        try {
            $parsed = CarbonImmutable::parse($value);
        } catch (Throwable $exception) {
            throw GraphqlError::invalidArgument('DateTime ist kein gültiger ISO-8601-Zeitpunkt.', $exception);
        }

        return $parsed->utc();
    }
}
