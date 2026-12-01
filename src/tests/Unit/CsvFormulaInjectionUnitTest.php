<?php

namespace Tests\Unit;

use App\Reports\AbstractCSVReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests spreadsheet formula escaping used by CSV report exports.
 */
class CsvFormulaInjectionUnitTest extends TestCase
{
    /**
     * Ensure formula marker characters are prefixed with a single quote.
     *
     * @param  bool|float|int|string|null  $value  CSV cell content.
     * @param  bool|float|int|string|null  $expected  Expected escaped content.
     */
    #[DataProvider('formulaCells')]
    public function test_formula_prefixes_are_escaped(bool|float|int|string|null $value, bool|float|int|string|null $expected): void
    {
        self::assertSame($expected, AbstractCSVReport::escapeFormulaInCsvCell($value));
    }

    /**
     * Provide formula and ordinary CSV cell values.
     *
     * @return array<string, array{bool|float|int|string|null, bool|float|int|string|null}>
     */
    public static function formulaCells(): array
    {
        return [
            'equals' => ['=1+1', "'=1+1"],
            'plus' => ['+1+1', "'+1+1"],
            'minus' => ['-1+1', "'-1+1"],
            'at' => ['@SUM(A1:A2)', "'@SUM(A1:A2)"],
            'tab' => ["\t=1+1", "'\t=1+1"],
            'null byte' => ["\0=1+1", "'\0=1+1"],
            'carriage return' => ["\r=1+1", "'\r=1+1"],
            'line feed' => ["\n=1+1", "'\n=1+1"],
            'ordinary text' => ['Pfarrplaner', 'Pfarrplaner'],
            'quoted text' => ['"=1+1', '"=1+1'],
            'negative integer' => [-12, -12],
        ];
    }
}
