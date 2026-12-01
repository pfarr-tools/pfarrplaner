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

declare(strict_types=1);

use App\Support\OpenXmlConformanceValidator;

require __DIR__.'/../vendor/autoload.php';

/**
 * Validiert eine Office-Datei und schreibt Befunde nach STDERR.
 *
 * @param  string  $path  Pfad der zu prüfenden Datei.
 * @param  OpenXmlConformanceValidator  $validator  Zu verwendender Prüfer.
 * @param  string|null  $packageType  Erzwungener Pakettyp für Dateien ohne Endung.
 * @return bool Wahr, wenn die Datei ohne Befund geprüft wurde.
 */
function validateOfficeFile(string $path, OpenXmlConformanceValidator $validator, ?string $packageType): bool
{
    $findings = $validator->validate($path, $packageType);
    foreach ($findings as $finding) {
        fwrite(STDERR, $path.': '.$finding.PHP_EOL);
    }

    return $findings === [];
}

/** @var list<string> $arguments */
$arguments = array_slice($argv, 1);
$directory = null;
$packageType = null;
/** @var list<string> $paths */
$paths = [];

foreach ($arguments as $argument) {
    if (str_starts_with($argument, '--dir=')) {
        $directory = substr($argument, strlen('--dir='));

        continue;
    }
    if (str_starts_with($argument, '--type=')) {
        $candidate = strtolower(substr($argument, strlen('--type=')));
        if (! in_array($candidate, [OpenXmlConformanceValidator::TYPE_DOCX, OpenXmlConformanceValidator::TYPE_XLSX, OpenXmlConformanceValidator::TYPE_PPTX], true)) {
            fwrite(STDERR, 'Unbekannter Pakettyp: '.$candidate.PHP_EOL);
            exit(2);
        }
        $packageType = $candidate;

        continue;
    }
    if (str_starts_with($argument, '--')) {
        fwrite(STDERR, 'Unbekannte Option: '.$argument.PHP_EOL);
        exit(2);
    }
    $paths[] = $argument;
}

if ($directory !== null) {
    if (! is_dir($directory)) {
        fwrite(STDERR, 'Verzeichnis nicht gefunden: '.$directory.PHP_EOL);
        exit(2);
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
    foreach ($iterator as $file) {
        if ($file->isFile() && in_array(strtolower($file->getExtension()), ['docx', 'xlsx', 'pptx', 'pptm'], true)) {
            $paths[] = $file->getPathname();
        }
    }
}

if ($paths === []) {
    fwrite(STDERR, "Verwendung: php scripts/check-openxml.php [--dir=VERZEICHNIS] [--type=docx|xlsx|pptx] DATEI ...\n");
    exit(2);
}

$validator = new OpenXmlConformanceValidator;
$failures = 0;
foreach ($paths as $path) {
    if (! is_file($path)) {
        fwrite(STDERR, 'Datei nicht gefunden: '.$path.PHP_EOL);
        $failures++;

        continue;
    }
    if (! validateOfficeFile($path, $validator, $packageType)) {
        $failures++;
    }
}

printf("OpenXML-Prüfung: %d Datei(en), %d mit Befund\n", count($paths), $failures);
exit($failures === 0 ? 0 : 1);
