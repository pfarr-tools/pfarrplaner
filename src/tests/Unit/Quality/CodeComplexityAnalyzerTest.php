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
            ['type' => 'class', 'name' => 'Example', 'lineCount' => 11, 'publicMethodCount' => 1, 'importCount' => 0],
            [
                'type' => 'function',
                'name' => 'decide',
                'lineCount' => 8,
                'parameterCount' => 2,
                'nesting' => 1,
                'cyclomaticComplexity' => 3,
                'npathComplexity' => 4,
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
                'npathComplexity' => 3,
            ],
            [
                'type' => 'function',
                'name' => '{closure}',
                'lineCount' => 1,
                'parameterCount' => 1,
                'nesting' => 0,
                'cyclomaticComplexity' => 1,
                'npathComplexity' => 1,
            ],
            ['type' => 'class', 'name' => '{anonymous}', 'lineCount' => 11, 'publicMethodCount' => 1, 'importCount' => 0],
            [
                'type' => 'function',
                'name' => 'work',
                'lineCount' => 8,
                'parameterCount' => 1,
                'nesting' => 2,
                'cyclomaticComplexity' => 3,
                'npathComplexity' => 5,
            ],
        ], $metrics);
    }

    /** Prüft die multiplikative Verknüpfung aufeinanderfolgender Verzweigungen. */
    public function test_measures_npath_for_sequences(): void
    {
        $source = <<<'PHP'
<?php
function branches(int $first, int $second): void
{
    if ($first > 0) {
        $first--;
    }
    if ($second > 0) {
        $second--;
    }
}
PHP;

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);

        $this->assertSame([3], array_column($metrics, 'cyclomaticComplexity'));
        $this->assertSame([9], array_column($metrics, 'npathComplexity'));
    }

    /** Prüft NPath-Werte für Schleifen, Switch, Try/Catch und Kurzschlussoperatoren. */
    public function test_measures_npath_for_control_structures(): void
    {
        $source = <<<'PHP'
<?php
function loops(array $items): int
{
    $total = 0;
    foreach ($items as $item) {
        if ($item > 0) {
            $total += $item;
        }
    }

    return $total;
}
function choose(int $value): int
{
    switch ($value) {
        case 1:
            return 10;
        case 2:
            return 20;
        default:
            return 0;
    }
}
function guarded(bool $flag): bool
{
    try {
        return $flag && true;
    } catch (Throwable $error) {
        return false;
    } finally {
        cleanup();
    }
}
PHP;

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);

        $this->assertSame([5, 4, 3], array_column($metrics, 'npathComplexity'));
    }

    /** Prüft, dass die Pfadzahl bei vielen Verzweigungen auf eine Million gesättigt wird. */
    public function test_saturates_npath_to_avoid_overflow(): void
    {
        $source = <<<'PHP'
<?php
function saturated(int $value): void
{
PHP;
        for ($index = 0; $index < 25; $index++) {
            $source .= "    if (\$value > {$index}) {\n        \$value--;\n    }\n";
        }
        $source .= "}\n";

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);

        $this->assertSame([1_000_000], array_column($metrics, 'npathComplexity'));
    }

    /** Prüft die Zählung öffentlicher Methoden und dateiweit gültiger Klassenimporte. */
    public function test_measures_class_metrics(): void
    {
        $source = <<<'PHP'
<?php
namespace App\Example;

use App\Models\City;
use App\Models\Service;
use App\Models\User as Person;
use App\Models\{Parish, Street};
use function strlen;
use const PHP_EOL;

class First
{
    public function one(): void {}
    protected function hidden(): void {}
    private function secret(): void {}
    public static function four(): void {}
}

class Second
{
    public function only(): void {}
}
PHP;

        $metrics = (new CodeComplexityAnalyzer)->analyze($source);
        $classes = [];
        foreach ($metrics as $metric) {
            if ($metric['type'] === 'class') {
                $classes[] = $metric;
            }
        }

        $this->assertSame(['First', 'Second'], array_column($classes, 'name'));
        $this->assertSame([2, 1], array_column($classes, 'publicMethodCount'));
        $this->assertSame([5, 5], array_column($classes, 'importCount'));
    }
}
