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

declare(strict_types=1);

use App\Support\CodeComplexityAnalyzer;
use PhpParser\Error;

require __DIR__.'/../vendor/autoload.php';

/**
 * Reports soft readability thresholds as non-blocking review hints.
 */
$root = dirname(__DIR__);
$thresholds = [
    'functionLines' => 50,
    'classLines' => 400,
    'parameters' => 5,
    'nesting' => 3,
    'complexity' => 10,
    'npath' => 200,
    'publicMethods' => 20,
    'imports' => 15,
];
$warnings = [];
$analyzer = new CodeComplexityAnalyzer;

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app'));
foreach ($iterator as $file) {
    if (! $file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $source = file_get_contents($file->getPathname());
    if ($source === false) {
        continue;
    }

    $path = substr($file->getPathname(), strlen($root) + 1);

    try {
        $metrics = $analyzer->analyze($source);
    } catch (Error $error) {
        $warnings[] = sprintf('%s: Quelltext konnte nicht analysiert werden: %s', $path, $error->getMessage());

        continue;
    }

    foreach ($metrics as $metric) {
        $declaration = sprintf(
            '%s %s',
            $metric['type'] === 'class' ? 'Klasse' : 'Funktion',
            $metric['name'],
        );

        if ($metric['type'] === 'class') {
            if ($metric['lineCount'] > $thresholds['classLines']) {
                $warnings[] = sprintf(
                    '%s: %s hat %d Zeilen (Richtwert %d)',
                    $path,
                    $declaration,
                    $metric['lineCount'],
                    $thresholds['classLines'],
                );
            }

            $publicMethods = $metric['publicMethodCount'] ?? 0;
            if ($publicMethods > $thresholds['publicMethods']) {
                $warnings[] = sprintf(
                    '%s: %s hat %d öffentliche Methoden (Richtwert %d)',
                    $path,
                    $declaration,
                    $publicMethods,
                    $thresholds['publicMethods'],
                );
            }

            $importCount = $metric['importCount'] ?? 0;
            if ($importCount > $thresholds['imports']) {
                $warnings[] = sprintf(
                    '%s: %s verwendet %d Klassenimports (Richtwert %d)',
                    $path,
                    $declaration,
                    $importCount,
                    $thresholds['imports'],
                );
            }

            continue;
        }

        if ($metric['lineCount'] > $thresholds['functionLines']) {
            $warnings[] = sprintf(
                '%s: %s hat %d Zeilen (Richtwert %d)',
                $path,
                $declaration,
                $metric['lineCount'],
                $thresholds['functionLines'],
            );
        }

        $parameterCount = $metric['parameterCount'] ?? 0;
        if ($parameterCount > $thresholds['parameters']) {
            $warnings[] = sprintf(
                '%s: %s hat %d Parameter (Richtwert %d)',
                $path,
                $declaration,
                $parameterCount,
                $thresholds['parameters'],
            );
        }

        $nesting = $metric['nesting'] ?? 0;
        if ($nesting > $thresholds['nesting']) {
            $warnings[] = sprintf(
                '%s: %s hat eine Verschachtelungstiefe von %d (Richtwert %d)',
                $path,
                $declaration,
                $nesting,
                $thresholds['nesting'],
            );
        }

        $complexity = $metric['cyclomaticComplexity'] ?? 0;
        if ($complexity > $thresholds['complexity']) {
            $warnings[] = sprintf(
                '%s: %s hat eine zyklomatische Komplexität von %d (Richtwert %d)',
                $path,
                $declaration,
                $complexity,
                $thresholds['complexity'],
            );
        }

        $npath = $metric['npathComplexity'] ?? 0;
        if ($npath > $thresholds['npath']) {
            $warnings[] = sprintf(
                '%s: %s hat eine NPath-Komplexität von %d (Richtwert %d)',
                $path,
                $declaration,
                $npath,
                $thresholds['npath'],
            );
        }
    }
}

if ($warnings !== []) {
    fwrite(STDERR, "Komplexitätshinweise (nicht blockierend):\n".implode(PHP_EOL, $warnings).PHP_EOL);
}
printf("Komplexitätsprüfung abgeschlossen (%d Hinweis(e)).\n", count($warnings));
