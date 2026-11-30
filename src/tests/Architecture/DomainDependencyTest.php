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

namespace Tests\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Prevents new dependencies between the domain folders below app/Models.
 */
class DomainDependencyTest extends TestCase
{
    /** @var string Pfad zur Baseline mit bekannten Querverbindungen. */
    private const BASELINE = __DIR__.'/../../quality/architecture-domain-edges.txt';

    /**
     * Keine neuen Abhängigkeiten zwischen fachlichen Modellbereichen.
     */
    public function test_no_new_cross_domain_dependencies(): void
    {
        $actual = $this->edges();
        $baseline = $this->baseline();

        if (getenv('ARCH_GENERATE_BASELINE') === '1') {
            file_put_contents(self::BASELINE, implode("\n", $actual)."\n");
            self::assertNotSame([], $actual);

            return;
        }

        $new = array_values(array_diff($actual, $baseline));
        $obsolete = array_values(array_diff($baseline, $actual));

        self::assertSame([], $new, 'Neue fachliche Querabhängigkeiten: '.implode(' | ', $new));
        self::assertSame([], $obsolete, 'Veraltete Baseline-Einträge bitte entfernen: '.implode(' | ', $obsolete));
    }

    /**
     * Ermittelt alle Querabhängigkeiten zwischen Modulordnern unter Models/.
     *
     * @return list<string> Normalisierte Kanten "Quelle -> Ziel".
     */
    private function edges(): array
    {
        $root = dirname(__DIR__, 2).'/app/Models';
        $edges = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            $parts = explode('/', $relative);
            if (count($parts) < 2) {
                continue;
            }
            $source = $parts[0];
            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                continue;
            }
            preg_match_all('/^\s*use\s+App\\\\Models\\\\([A-Za-z]+)/m', $contents, $matches);
            foreach ($matches[1] as $target) {
                if ($target === $source) {
                    continue;
                }
                $edges[$source.' -> '.$target] = true;
            }
        }

        $result = array_keys($edges);
        sort($result);

        return $result;
    }

    /**
     * Liest die dokumentierten Bestandskanten.
     *
     * @return list<string> Kanten aus der Baseline.
     */
    private function baseline(): array
    {
        if (! is_file(self::BASELINE)) {
            return [];
        }
        $contents = file_get_contents(self::BASELINE);

        return $contents === false
            ? []
            : array_values(array_filter(explode("\n", $contents), static fn (string $line): bool => $line !== ''));
    }
}
