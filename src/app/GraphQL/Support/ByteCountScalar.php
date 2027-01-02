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
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\StringValueNode;
use GraphQL\Type\Definition\ScalarType;

/**
 * GraphQL-Scalar für nicht-negative Byteanzahlen als dezimale Zeichenkette.
 */
final class ByteCountScalar extends ScalarType
{
    /**
     * Erzeugt den ByteCount-Scalar mit fester Beschreibung.
     */
    public function __construct()
    {
        parent::__construct([
            'name' => 'ByteCount',
            'description' => "Nicht-negative Dateigröße in Bytes, serialisiert als dezimale Zeichenkette, damit\nkeine 32-Bit- oder JavaScript-Präzisionsgrenzen verletzt werden.",
        ]);
    }

    /**
     * Serialisiert eine Byteanzahl ohne 32-Bit- oder JavaScript-Präzisionsverlust.
     *
     * @param  mixed  $value  Interner Wert.
     */
    public function serialize(mixed $value): string
    {
        if (is_int($value) || is_string($value)) {
            $text = (string) $value;
            if (ctype_digit($text)) {
                return ltrim($text, '0') === '' ? '0' : ltrim($text, '0');
            }
        }
        throw GraphqlError::invalidArgument('ByteCount konnte nicht serialisiert werden.');
    }

    /**
     * Parst eine Byteanzahl aus einer Variable.
     *
     * @param  mixed  $value  Eingabewert.
     */
    public function parseValue(mixed $value): string
    {
        if (is_int($value) && $value >= 0) {
            return (string) $value;
        }
        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            return $this->serialize($value);
        }
        throw GraphqlError::invalidArgument('ByteCount erwartet eine nicht-negative Ganzzahl.');
    }

    /**
     * Parst eine Byteanzahl aus einem Literal.
     *
     * @param  Node  $valueNode  Literal-Knoten.
     * @param  array<string, mixed>|null  $variables  Variablenwerte.
     */
    public function parseLiteral(Node $valueNode, ?array $variables = null): string
    {
        if ($valueNode instanceof StringValueNode) {
            return $this->parseValue($valueNode->value);
        }
        if ($valueNode instanceof IntValueNode) {
            return $this->parseValue($valueNode->value);
        }
        throw GraphqlError::invalidArgument('ByteCount erwartet eine nicht-negative Ganzzahl.');
    }
}
