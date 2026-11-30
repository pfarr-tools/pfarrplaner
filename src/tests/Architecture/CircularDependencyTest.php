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
 * Detects circular dependencies between the documented architecture layers.
 */
class CircularDependencyTest extends TestCase
{
    /** @var string Pfad zur Baseline mit bekannten Zyklen. */
    private const BASELINE = __DIR__.'/../../quality/architecture-cycles.txt';

    /** @var list<string> Architekturschichten, deren Abhängigkeiten geprüft werden. */
    private const LAYERS = [
        'Actions',
        'Calendars',
        'Contracts',
        'Documents',
        'HomeScreen',
        'HomeScreens',
        'Http',
        'Integrations',
        'Models',
        'Reports',
        'Services',
        'UI',
    ];

    /**
     * Keine neuen zirkulären Abhängigkeiten zwischen Architekturschichten.
     */
    public function test_no_new_circular_dependencies(): void
    {
        $actual = $this->cycles();

        if (getenv('ARCH_GENERATE_BASELINE') === '1') {
            file_put_contents(self::BASELINE, implode("\n", $actual)."\n");
            self::assertNotSame([], $actual);

            return;
        }

        $baseline = $this->baseline();

        $new = array_values(array_diff($actual, $baseline));
        $obsolete = array_values(array_diff($baseline, $actual));

        self::assertSame([], $new, 'Neue zirkuläre Abhängigkeiten: '.implode(' | ', $new));
        self::assertSame([], $obsolete, 'Veraltete Baseline-Einträge bitte entfernen: '.implode(' | ', $obsolete));
    }

    /**
     * Ermittelt alle Zyklen zwischen den Architekturschichten.
     *
     * @return list<string> Normalisierte Zyklen (sortierte Schichtnamen).
     */
    private function cycles(): array
    {
        $graph = $this->dependencyGraph();
        $found = [];

        foreach (array_keys($graph) as $start) {
            $this->walk($start, $start, [$start], $graph, $found);
        }

        $normalized = array_map(
            static fn (array $cycle): string => implode(',', $cycle),
            $found
        );
        sort($normalized);

        return array_values(array_unique($normalized));
    }

    /**
     * Durchsucht den Graphen ab einer Startschicht nach Rückkanten.
     *
     * @param  string  $start  Startschicht.
     * @param  string  $current  Aktuelle Schicht.
     * @param  list<string>  $path  Bereits besuchte Schichten.
     * @param  array<string, list<string>>  $graph  Abhängigkeitsgraph.
     * @param  list<list<string>>  $found  Gefundene Zyklen.
     */
    private function walk(string $start, string $current, array $path, array $graph, array &$found): void
    {
        $neighbours = $graph[$current] ?? [];
        foreach ($neighbours as $next) {
            if ($next === $start && count($path) > 1) {
                $cycle = $path;
                sort($cycle);
                $found[] = $cycle;

                continue;
            }
            if (in_array($next, $path, true)) {
                continue;
            }
            $this->walk($start, $next, [...$path, $next], $graph, $found);
        }
    }

    /**
     * Baut den Abhängigkeitsgraphen zwischen den Architekturschichten.
     *
     * @return array<string, list<string>> Sortierte Nachbarschaften.
     */
    private function dependencyGraph(): array
    {
        $root = dirname(__DIR__, 2).'/app';
        /** @var array<string, list<string>> $graph */
        $graph = [];

        foreach (self::LAYERS as $layer) {
            $graph[$layer] = [];
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$layer));
            foreach ($files as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                if ($source === false) {
                    continue;
                }
                preg_match_all('/^\s*use\s+App\\\\([A-Za-z]+)/m', $source, $matches);
                foreach ($matches[1] as $target) {
                    if (in_array($target, self::LAYERS, true) && $target !== $layer) {
                        $graph[$layer][] = $target;
                    }
                }
            }
            $graph[$layer] = array_values(array_unique($graph[$layer]));
            sort($graph[$layer]);
        }

        return $graph;
    }

    /**
     * Liest die dokumentierten Bestandszyklen.
     *
     * @return list<string> Normalisierte Zyklen aus der Baseline.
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
