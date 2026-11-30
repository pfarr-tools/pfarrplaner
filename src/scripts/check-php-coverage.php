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

/**
 * Checks measured PHP line coverage against the established baseline ratchet.
 *
 * @param  array<int, string>  $arguments  Command-line arguments.
 * @return int Process exit code.
 */
function checkPhpCoverage(array $arguments): int
{
    $coverageFile = $arguments[1] ?? 'storage/app/php-coverage/clover.xml';

    if (! is_file($coverageFile)) {
        fwrite(STDERR, "Clover-Coverage-Datei fehlt: {$coverageFile}\n");

        return 2;
    }

    $coverage = simplexml_load_file($coverageFile);
    $metrics = $coverage === false ? false : $coverage->project->metrics;

    if ($metrics === false || $metrics === null) {
        fwrite(STDERR, "Clover-Coverage-Datei enthält keine Projektmetriken.\n");

        return 2;
    }

    $statements = (int) $metrics['statements'];
    $coveredStatements = (int) $metrics['coveredstatements'];
    $baselineStatements = 27546;
    $baselineCoveredStatements = 9051;

    if ($statements === 0) {
        fwrite(STDERR, "PHP-Coverage enthält keine ausführbaren Zeilen.\n");

        return 2;
    }

    $percentage = $coveredStatements / $statements * 100;
    $baselinePercentage = $baselineCoveredStatements / $baselineStatements * 100;
    $formattedCoverage = number_format($percentage, 2, ',', '.');
    $formattedBaseline = number_format($baselinePercentage, 2, ',', '.');

    printf(
        "PHP-Line-Coverage: %s %% (%d/%d), Mindestwert: %s %% (%d/%d).\n",
        $formattedCoverage,
        $coveredStatements,
        $statements,
        $formattedBaseline,
        $baselineCoveredStatements,
        $baselineStatements,
    );

    if ($coveredStatements * $baselineStatements < $baselineCoveredStatements * $statements) {
        fwrite(STDERR, "PHP-Line-Coverage liegt unter dem festgelegten Ratchet.\n");

        return 1;
    }

    return 0;
}

exit(checkPhpCoverage($argv));
