<?php

declare(strict_types=1);

/**
 * Static accessibility checks for Blade and Vue templates.
 *
 * Finds image tags without an alt attribute and html tags without a lang
 * attribute. Existing findings are documented in quality/a11y-baseline.txt;
 * new violations in changed templates fail the check.
 */
$root = dirname(__DIR__);
$baselinePath = $root.'/quality/a11y-baseline.txt';
$generateBaseline = in_array('--generate-baseline', $argv, true);

/** @var list<string> $paths */
$paths = [];
foreach (['resources/views', 'resources/js'] as $directory) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory));
    foreach ($iterator as $file) {
        if (! $file->isFile() || ! in_array($file->getExtension(), ['php', 'vue'], true)) {
            continue;
        }
        if (str_contains($file->getPathname(), '/vendor/')) {
            continue;
        }
        $paths[] = $file->getPathname();
    }
}

sort($paths);

/**
 * Detect accessibility violations in a single template.
 *
 * @param  string  $path  Absolute template path.
 * @return list<string> Violations formatted as path:line:rule.
 */
function findA11yViolations(string $path): array
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        return [];
    }

    $relative = str_replace(dirname(__DIR__).'/', '', $path);
    $violations = [];

    if (preg_match_all('/<img\b[^>]*>/i', $contents, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as [$tag, $offset]) {
            if (! preg_match('/\balt\s*=/i', $tag)) {
                $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
                $violations[] = sprintf('%s:%d:img-alt', $relative, $line);
            }
        }
    }

    if (preg_match_all('/<html\b[^>]*>/i', $contents, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as [$tag, $offset]) {
            if (! preg_match('/\blang\s*=/i', $tag)) {
                $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
                $violations[] = sprintf('%s:%d:html-lang', $relative, $line);
            }
        }
    }

    return $violations;
}

$violations = [];
foreach ($paths as $path) {
    $violations = array_merge($violations, findA11yViolations($path));
}
sort($violations);

if ($generateBaseline) {
    file_put_contents($baselinePath, implode("\n", $violations)."\n");
    fwrite(STDERR, sprintf("Barrierefreiheits-Baseline geschrieben: %d Altlasten\n", count($violations)));
    exit(0);
}

$baseline = is_file($baselinePath)
    ? array_fill_keys(file($baselinePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), true)
    : [];

$new = array_values(array_filter($violations, static fn (string $violation): bool => ! isset($baseline[$violation])));
$obsolete = array_values(array_filter(
    array_keys($baseline),
    static fn (string $violation): bool => ! in_array($violation, $violations, true)
));

if ($new !== [] || $obsolete !== []) {
    if ($new !== []) {
        fwrite(STDERR, "Neue Barrierefreiheitsverstöße:\n".implode("\n", $new)."\n");
    }
    if ($obsolete !== []) {
        fwrite(STDERR, "Veraltete Baseline-Einträge (bitte entfernen):\n".implode("\n", $obsolete)."\n");
    }
    exit(1);
}

printf("Barrierefreiheitsprüfung bestanden (%d dokumentierte Altlasten).\n", count($baseline));
