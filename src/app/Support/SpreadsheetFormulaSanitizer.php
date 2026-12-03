<?php

namespace App\Support;

/**
 * Neutralizes leading spreadsheet formula markers in text values.
 *
 * Spreadsheet applications interpret a leading "=", "+", "-", "@", tab or
 * carriage return as the start of a formula. Free text from users must
 * therefore be prefixed with an apostrophe before it reaches a cell. The same
 * rule is used by CSV and XLSX exports so both paths behave identically.
 */
class SpreadsheetFormulaSanitizer
{
    /**
     * Prefix formula marker characters in any cell value.
     *
     * Non-string values are returned unchanged. In particular numeric values
     * keep their type and intentionally generated formulas are not affected,
     * because callers pass those values directly to the spreadsheet writer.
     *
     * @param  mixed  $value  Untrusted cell value from a report.
     * @return mixed Escaped string or the original non-string value.
     */
    public static function escapeFormulaInCell(mixed $value): mixed
    {
        if (is_string($value)) {
            return self::escapeString($value);
        }

        return $value;
    }

    /**
     * Prefix formula marker characters in a scalar cell value.
     *
     * This typed variant keeps the CSV export's declared return type intact.
     *
     * @param  bool|float|int|string|null  $value  Untrusted cell value from a CSV report.
     * @return bool|float|int|string|null Escaped string or the original non-string value.
     */
    public static function escapeFormulaInScalarCell(bool|float|int|string|null $value): bool|float|int|string|null
    {
        if (is_string($value)) {
            return self::escapeString($value);
        }

        return $value;
    }

    /**
     * Prefix the escape marker for a text value with a dangerous first character.
     *
     * @param  string  $value  Untrusted text value.
     * @return string Text that a spreadsheet reads as a literal value.
     */
    private static function escapeString(string $value): string
    {
        return preg_match('/^[=+@\\t\\0\\r\\n-]/', $value) === 1 ? "'".$value : $value;
    }
}
