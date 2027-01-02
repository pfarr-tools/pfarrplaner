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

/**
 * GraphQL-Scalar für Kalendertage im Format YYYY-MM-DD in Europe/Berlin.
 */
final class DateScalar extends ScalarType
{
    /**
     * Erzeugt den Date-Scalar mit fester Beschreibung.
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'Date',
            'description' => 'Kalendertag im Format YYYY-MM-DD in der fachlichen Zeitzone Europe/Berlin.',
        ]);
    }

    /**
     * Serialisiert einen Kalendertag.
     *
     * @param  mixed  $value  Interner Wert.
     */
    public function serialize(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone('Europe/Berlin')->format('Y-m-d');
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return $value;
        }
        throw GraphqlError::invalidArgument('Date konnte nicht serialisiert werden.');
    }

    /**
     * Parst einen Kalendertag aus einer Variable.
     *
     * @param  mixed  $value  Eingabewert.
     */
    public function parseValue(mixed $value): string
    {
        if (! is_string($value)) {
            throw GraphqlError::invalidArgument('Date erwartet YYYY-MM-DD.');
        }

        return $this->parseDate($value);
    }

    /**
     * Parst einen Kalendertag aus einem Literal.
     *
     * @param  Node  $valueNode  Literal-Knoten.
     * @param  array<string, mixed>|null  $variables  Variablenwerte.
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): string
    {
        if (! $valueNode instanceof StringValueNode) {
            throw GraphqlError::invalidArgument('Date erwartet ein Zeichenketten-Literal.');
        }

        return $this->parseDate($valueNode->value);
    }

    /**
     * Prüft ein striktes Datumsformat und ein kalendarisch gültiges Datum.
     */
    private function parseDate(string $value): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw GraphqlError::invalidArgument('Date erwartet YYYY-MM-DD.');
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $value) {
            throw GraphqlError::invalidArgument('Date ist kein gültiger Kalendertag.');
        }

        return $value;
    }
}
