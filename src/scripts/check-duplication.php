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

use App\Support\CodeDuplicationDetector;

require __DIR__.'/../vendor/autoload.php';

/**
 * Reports cross-file token duplicates as non-blocking review hints.
 */
$root = dirname(__DIR__);
$maximumHints = 25;
$sources = [];

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app'));
foreach ($iterator as $file) {
    if (! $file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }

    $source = file_get_contents($file->getPathname());
    if ($source === false) {
        continue;
    }

    $sources[substr($file->getPathname(), strlen($root) + 1)] = $source;
}

$duplicates = (new CodeDuplicationDetector)->analyze($sources);
$hints = [];
foreach (array_slice($duplicates, 0, $maximumHints) as $duplicate) {
    $locations = [];
    foreach ($duplicate['locations'] as $location) {
        $locations[] = sprintf('%s:%d', $location['path'], $location['line']);
    }

    $hints[] = sprintf(
        '%s: %d Token dateiübergreifend dupliziert',
        implode(' und ', $locations),
        $duplicate['tokenCount'],
    );
}

if ($hints !== []) {
    fwrite(STDERR, "Duplikathinweise (nicht blockierend, ab 8 normalisierten Token):\n".implode(PHP_EOL, $hints).PHP_EOL);
}
printf(
    "Duplikatprüfung abgeschlossen (%d Hinweis(e), davon %d angezeigt).\n",
    count($duplicates),
    count($hints),
);
