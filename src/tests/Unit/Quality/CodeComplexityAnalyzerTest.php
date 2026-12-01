<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace Tests\Unit\Quality;

use App\Support\CodeComplexityAnalyzer;
use PHPUnit\Framework\TestCase;

/** Prüft die Strukturmetriken des Komplexitätsanalysators an festen PHP-Beispielen. */
class CodeComplexityAnalyzerTest extends TestCase
{
    /** Prüft Zeilen-, Parameter-, Verschachtelungs- und Komplexitätswerte einer Methode. */
    public function test_measures_function_metrics(): void
    {
        $source = <<<'PHP'
<?php
class Example
{
    public function decide(int $first, string $second): bool
    {
        if ($first > 0 && $second !== '') {
            return true;
        }

        return false;
    }
}
PHP;

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);

        $this->assertSame([
            ['type' => 'class', 'name' => 'Example', 'lineCount' => 11],
            [
                'type' => 'function',
                'name' => 'decide',
                'lineCount' => 8,
                'parameterCount' => 2,
                'nesting' => 1,
                'cyclomaticComplexity' => 3,
            ],
        ], $metrics);
    }

    /** Prüft die Namen anonymer Deklarationen sowie verschachtelte Kontrollstrukturen. */
    public function test_names_closures_and_anonymous_classes(): void
    {
        $source = <<<'PHP'
<?php
$closure = function (int $value): int {
    return $value > 1 ? $value : 0;
};
$arrow = fn (int $value): int => $value;
$anonymous = new class
{
    public function work(int $count): void
    {
        foreach ([1, 2] as $item) {
            if ($item > 1) {
                continue;
            }
        }
    }
};
PHP;

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);

        $this->assertSame([
            [
                'type' => 'function',
                'name' => '{closure}',
                'lineCount' => 3,
                'parameterCount' => 1,
                'nesting' => 0,
                'cyclomaticComplexity' => 2,
            ],
            [
                'type' => 'function',
                'name' => '{closure}',
                'lineCount' => 1,
                'parameterCount' => 1,
                'nesting' => 0,
                'cyclomaticComplexity' => 1,
            ],
            ['type' => 'class', 'name' => '{anonymous}', 'lineCount' => 11],
            [
                'type' => 'function',
                'name' => 'work',
                'lineCount' => 8,
                'parameterCount' => 1,
                'nesting' => 2,
                'cyclomaticComplexity' => 3,
            ],
        ], $metrics);
    }
}
