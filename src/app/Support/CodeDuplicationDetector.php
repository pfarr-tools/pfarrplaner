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

namespace App\Support;

/** Finds cross-file duplicate token sequences in PHP sources. */
final class CodeDuplicationDetector
{
    /** Default minimum length of a reported duplicate sequence. */
    private const DEFAULT_MINIMUM_TOKENS = 8;

    /**
     * Compare normalized PHP tokens of several sources and report duplicated sequences.
     *
     * Whitespace, comments and PHP tags are ignored. Variable names, string literals and numbers are
     * normalized so structural copies are found even when names or values differ. Sources are processed
     * in sorted path order; for each sequence the earliest occurrence in each file is extended to the
     * longest common run. Only the beginning of a run is reported, with the first path as anchor.
     *
     * @param  array<string, string>  $sources  Source code keyed by path.
     * @param  int  $minimumTokens  Shortest duplicate sequence to report; values below two are clamped.
     * @return list<array{tokenCount: int, locations: list<array{path: string, line: int}>}> Duplicate runs with token count and source positions.
     */
    public function analyze(array $sources, int $minimumTokens = self::DEFAULT_MINIMUM_TOKENS): array
    {
        $minimumTokens = max(2, $minimumTokens);
        ksort($sources);

        $tokenized = [];
        foreach ($sources as $path => $source) {
            $tokenized[$path] = $this->tokenize($source);
        }
        unset($sources);

        $windows = [];
        foreach ($tokenized as $path => $tokens) {
            $tokenCount = count($tokens['texts']);
            for ($index = 0; $index + $minimumTokens <= $tokenCount; $index++) {
                $window = array_slice($tokens['texts'], $index, $minimumTokens);
                $key = hash('sha256', implode("\x1F", $window), true);
                if (! isset($windows[$key])) {
                    $windows[$key] = [];
                }
                if (! isset($windows[$key][$path])) {
                    $windows[$key][$path] = $index;
                }
            }
        }

        $duplicates = [];
        $seen = [];
        foreach ($windows as $occurrences) {
            if (count($occurrences) < 2) {
                continue;
            }

            $paths = array_keys($occurrences);
            $anchorPath = reset($paths);
            if ($anchorPath === false) {
                continue;
            }
            $anchorIndex = $occurrences[$anchorPath];
            $anchorTokens = $tokenized[$anchorPath];

            foreach (array_slice($paths, 1) as $path) {
                $index = $occurrences[$path];
                $otherTokens = $tokenized[$path];
                if ($anchorIndex > 0 && $index > 0
                    && $anchorTokens['texts'][$anchorIndex - 1] === $otherTokens['texts'][$index - 1]
                ) {
                    continue;
                }

                $length = $minimumTokens;
                while ($anchorIndex + $length < count($anchorTokens['texts'])
                    && $index + $length < count($otherTokens['texts'])
                    && $anchorTokens['texts'][$anchorIndex + $length] === $otherTokens['texts'][$index + $length]
                ) {
                    $length++;
                }

                $run = array_slice($anchorTokens['texts'], $anchorIndex, $length);
                $signature = hash('sha256', implode("\x1F", $run), true);
                if (isset($seen[$signature])) {
                    continue;
                }
                $seen[$signature] = true;

                $duplicates[] = [
                    'tokenCount' => $length,
                    'locations' => [
                        ['path' => $anchorPath, 'line' => $anchorTokens['lines'][$anchorIndex]],
                        ['path' => $path, 'line' => $otherTokens['lines'][$index]],
                    ],
                ];
            }
        }

        usort($duplicates, static function (array $left, array $right): int {
            $comparison = $right['tokenCount'] <=> $left['tokenCount'];
            if ($comparison !== 0) {
                return $comparison;
            }

            $comparison = strcmp($left['locations'][0]['path'], $right['locations'][0]['path']);
            if ($comparison !== 0) {
                return $comparison;
            }

            $comparison = $left['locations'][0]['line'] <=> $right['locations'][0]['line'];
            if ($comparison !== 0) {
                return $comparison;
            }

            return strcmp($left['locations'][1]['path'], $right['locations'][1]['path']);
        });

        return $duplicates;
    }

    /**
     * Convert source code to normalized token texts with their starting lines.
     *
     * @param  string  $source  PHP source code to tokenize.
     * @return array{texts: list<string>, lines: list<int>} Parallel lists of normalized tokens and line numbers.
     */
    private function tokenize(string $source): array
    {
        $texts = [];
        $lines = [];
        $line = 1;
        foreach (token_get_all($source) as $token) {
            if (is_array($token)) {
                [$id, $text, $tokenLine] = $token;
                $line = $tokenLine;
                if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT
                    || $id === T_OPEN_TAG || $id === T_CLOSE_TAG
                ) {
                    $line += substr_count($text, "\n");

                    continue;
                }

                $normalized = $this->normalizeToken($id, $text);
            } else {
                $text = $token;
                $normalized = $token;
            }

            $texts[] = $normalized;
            $lines[] = $line;
            $line += substr_count($text, "\n");
        }

        return ['texts' => $texts, 'lines' => $lines];
    }

    /**
     * Map token text to a stable representation for structural comparison.
     *
     * @param  int  $id  Token identifier returned by token_get_all().
     * @param  string  $text  Original token text.
     * @return string Normalized token text used for comparisons.
     */
    private function normalizeToken(int $id, string $text): string
    {
        if ($id === T_VARIABLE) {
            return '$variable';
        }

        if ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
            return "'value'";
        }

        if ($id === T_LNUMBER || $id === T_DNUMBER) {
            return 'number';
        }

        return $text;
    }
}
