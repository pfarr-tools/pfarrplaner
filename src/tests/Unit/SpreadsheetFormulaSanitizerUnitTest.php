<?php

namespace Tests\Unit;

use App\Reports\AbstractCSVReport;
use App\Support\SpreadsheetFormulaSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shared normalization for spreadsheet cell values.
 */
class SpreadsheetFormulaSanitizerUnitTest extends TestCase
{
    /**
     * Ensure dangerous leading markers are prefixed while other values stay unchanged.
     *
     * @param  bool|float|int|string|null  $value  Untrusted cell value.
     * @param  bool|float|int|string|null  $expected  Expected normalized value.
     */
    #[DataProvider('formulaCells')]
    public function test_formula_markers_are_escaped(bool|float|int|string|null $value, bool|float|int|string|null $expected): void
    {
        self::assertSame($expected, SpreadsheetFormulaSanitizer::escapeFormulaInCell($value));
    }

    /**
     * Ensure the CSV helper keeps using exactly the same escape rule.
     *
     * @param  bool|float|int|string|null  $value  Untrusted cell value.
     * @param  bool|float|int|string|null  $expected  Expected normalized value.
     */
    #[DataProvider('formulaCells')]
    public function test_csv_and_xlsx_exports_share_the_escape_rule(bool|float|int|string|null $value, bool|float|int|string|null $expected): void
    {
        self::assertSame(
            SpreadsheetFormulaSanitizer::escapeFormulaInCell($value),
            AbstractCSVReport::escapeFormulaInCsvCell($value)
        );
        self::assertSame($expected, AbstractCSVReport::escapeFormulaInCsvCell($value));
    }

    /**
     * Provide formula markers, ordinary values and non-string values.
     *
     * @return array<string, array{bool|float|int|string|null, bool|float|int|string|null}>
     */
    public static function formulaCells(): array
    {
        return [
            'equals' => ['=1+1', "'=1+1"],
            'hyperlink' => ['=HYPERLINK("https://example.test","click")', "'=HYPERLINK(\"https://example.test\",\"click\")"],
            'plus' => ['+1+1', "'+1+1"],
            'minus' => ['-1+1', "'-1+1"],
            'at' => ['@SUM(A1:A2)', "'@SUM(A1:A2)"],
            'tab' => ["\t=1+1", "'\t=1+1"],
            'null byte' => ["\0=1+1", "'\0=1+1"],
            'carriage return' => ["\r=1+1", "'\r=1+1"],
            'line feed' => ["\n=1+1", "'\n=1+1"],
            'ordinary text' => ['Pfarrplaner', 'Pfarrplaner'],
            'text with formula marker inside' => ['Text =1+1', 'Text =1+1'],
            'quoted text' => ['"=1+1', '"=1+1'],
            'negative integer' => [-12, -12],
            'positive float' => [12.5, 12.5],
            'null' => [null, null],
            'boolean' => [false, false],
        ];
    }
}
