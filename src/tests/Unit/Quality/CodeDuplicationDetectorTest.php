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

use App\Support\CodeDuplicationDetector;
use PHPUnit\Framework\TestCase;

/** Prüft den deterministischen, tokenbasierten Duplikatnachweis über mehrere Dateien. */
class CodeDuplicationDetectorTest extends TestCase
{
    /** Prüft Länge, Positionen und Sortierung eines dateiübergreifenden Duplikats. */
    public function test_detects_normalized_duplicate_across_files(): void
    {
        $first = <<<'PHP'
<?php

function calculateA(int $value): int
{
    $total = 0;
    if ($value > 10) {
        $total = $value * 2;
    }
    return $total;
}
PHP;
        $second = <<<'PHP'
<?php

// Andere Datei, gleicher Aufbau mit anderen Namen und Werten.
function calculateB(int $number): int
{
    $sum = 0;
    if ($number > 20) {
        $sum = $number * 3;
    }
    return $sum;
}
PHP;

        $duplicates = (new CodeDuplicationDetector)->analyze(['b.php' => $second, 'a.php' => $first]);

        $this->assertSame([
            [
                'tokenCount' => 29,
                'locations' => [
                    ['path' => 'a.php', 'line' => 3],
                    ['path' => 'b.php', 'line' => 4],
                ],
            ],
        ], $duplicates);
    }

    /** Prüft, dass Wiederholungen innerhalb einer Datei keine Hinweise erzeugen. */
    public function test_ignores_duplicates_within_one_file(): void
    {
        $source = <<<'PHP'
<?php
function calculateA(int $value): int
{
    $total = 0;
    if ($value > 10) {
        $total = $value * 2;
    }
    return $total;
}
function calculateB(int $number): int
{
    $sum = 0;
    if ($number > 20) {
        $sum = $number * 3;
    }
    return $sum;
}
PHP;

        $this->assertSame([], (new CodeDuplicationDetector)->analyze(['only.php' => $source]));
    }

    /** Prüft die einstellbare Mindestlänge und die Unabhängigkeit von Variablennamen und Zahlen. */
    public function test_respects_minimum_token_length(): void
    {
        $sources = [
            'a.php' => "<?php\n\$first = \$value + 1;\n",
            'b.php' => "<?php\n\$second = \$other + 2;\n",
        ];
        $detector = new CodeDuplicationDetector;

        $this->assertSame([], $detector->analyze($sources));
        $this->assertSame([
            [
                'tokenCount' => 6,
                'locations' => [
                    ['path' => 'a.php', 'line' => 2],
                    ['path' => 'b.php', 'line' => 2],
                ],
            ],
        ], $detector->analyze($sources, 4));
    }
}
