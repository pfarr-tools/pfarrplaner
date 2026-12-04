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

use PhpToken;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Enforce initial dependency boundaries between application areas.
 */
class ModuleDependencyTest extends TestCase
{
    /**
     * Application source root used by the dependency checks.
     *
     * @var string
     */
    private const APPLICATION_PATH = __DIR__.'/../../app';

    /**
     * Exact legacy namespace references temporarily permitted by the architecture rules.
     *
     * @var array<string, list<string>>
     */
    private const DOCUMENTED_EXCEPTIONS = [
        'Models/People/User.php' => [
            'App\\HomeScreens\\AbstractHomeScreen', // User::getHomeScreen() resolves the persisted screen selection.
        ],
    ];

    /**
     * Keep models and use-case actions independent from HTTP and rendering code.
     */
    public function test_models_and_actions_do_not_depend_on_http_or_rendering_modules(): void
    {
        $this->assertSame(
            [],
            $this->findForbiddenReferences(
                ['Models', 'Actions'],
                [
                    'App\\Http\\',
                    'App\\Reports\\',
                    'App\\Documents\\',
                    'App\\UI\\',
                    'App\\HomeScreen\\',
                    'App\\HomeScreens\\',
                ]
            )
        );
    }

    /**
     * Keep service orchestration independent from controller implementations.
     */
    public function test_services_do_not_depend_on_http_controllers(): void
    {
        $this->assertSame(
            [],
            $this->findForbiddenReferences(
                ['Services'],
                ['App\\Http\\Controllers\\']
            )
        );
    }

    /**
     * Keep the documented exception list free of stale entries.
     */
    public function test_documented_exceptions_still_reference_forbidden_names(): void
    {
        foreach (self::DOCUMENTED_EXCEPTIONS as $relativePath => $names) {
            $path = self::APPLICATION_PATH.'/'.$relativePath;
            self::assertFileExists($path);

            $source = file_get_contents($path);
            self::assertIsString($source);

            foreach ($names as $name) {
                self::assertContains(
                    $name,
                    $this->findForbiddenNames($source, [$name]),
                    $relativePath.' does not reference '.$name.' any more; remove the exception.'
                );
            }
        }
    }

    /**
     * Ensure the scanner recognizes imported and fully qualified namespace names.
     */
    public function test_namespace_scanner_detects_imported_and_fully_qualified_names(): void
    {
        $source = <<<'PHP'
            <?php
            use App\Http\Controllers\ExampleController as Controller;
            new \App\Reports\SummaryReport();
            PHP;

        self::assertSame(
            [
                'App\\Http\\Controllers\\ExampleController',
                'App\\Reports\\SummaryReport',
            ],
            $this->findForbiddenNames($source, ['App\\Http\\Controllers\\', 'App\\Reports\\'])
        );
    }

    /**
     * Apply the controller boundary to each class imported through a shared prefix.
     */
    public function test_namespace_scanner_detects_grouped_imports(): void
    {
        $source = <<<'PHP'
            <?php
            namespace App\Services;

            use App\Http\Controllers\{ServiceController, CalendarController};
            PHP;

        self::assertSame(
            ['App\\Http\\Controllers\\ServiceController', 'App\\Http\\Controllers\\CalendarController'],
            $this->findForbiddenNames($source, ['App\\Http\\Controllers\\'])
        );
    }

    /**
     * Resolve a namespace alias while permitting a sibling of the forbidden namespace.
     */
    public function test_namespace_scanner_resolves_namespace_aliases(): void
    {
        $source = <<<'PHP'
            <?php
            namespace App\Services;

            use App\Http as Web;

            Web\Controllers\ServiceController::class;
            Web\Resources\ServiceResource::class;
            PHP;

        self::assertSame(
            ['App\\Http\\Controllers\\ServiceController'],
            $this->findForbiddenNames($source, ['App\\Http\\Controllers\\'])
        );
    }

    /**
     * Find forbidden application namespace references in the selected source directories.
     *
     * @param  list<string>  $sourceDirectories  Application directories to inspect.
     * @param  list<string>  $forbiddenNamespaces  Namespace prefixes to reject.
     * @return list<string> Violations with source path and referenced class.
     */
    private function findForbiddenReferences(array $sourceDirectories, array $forbiddenNamespaces): array
    {
        $violations = [];

        foreach ($sourceDirectories as $sourceDirectory) {
            $path = self::APPLICATION_PATH.'/'.$sourceDirectory;
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));

            foreach ($files as $file) {
                if (! $file instanceof SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());
                if ($source === false) {
                    continue;
                }

                foreach ($this->findForbiddenNames($source, $forbiddenNamespaces) as $name) {
                    $relativePath = substr($file->getPathname(), strlen(self::APPLICATION_PATH) + 1);
                    if (in_array($name, self::DOCUMENTED_EXCEPTIONS[$relativePath] ?? [], true)) {
                        continue;
                    }
                    $violations[] = $relativePath.' references forbidden namespace '.$name;
                }
            }
        }

        sort($violations);

        return $violations;
    }

    /**
     * Scan imports and qualified names, resolving namespace aliases within their declaration scope.
     *
     * @param  string  $source  PHP source to inspect.
     * @param  list<string>  $forbiddenNamespaces  Namespace prefixes to reject.
     * @return list<string> Unique matching names in source order.
     */
    private function findForbiddenNames(string $source, array $forbiddenNamespaces): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source, TOKEN_PARSE),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $references = [];
        $aliases = [];
        $depth = 0;
        $namespaceDepth = 0;

        for ($index = 0, $length = count($tokens); $index < $length; $index++) {
            $token = $tokens[$index];
            if ($token->is(T_NAMESPACE)) {
                $aliases = [];
                $separator = $tokens[$index + 1]->is('{') ? $index + 1 : $index + 2;
                $namespaceDepth = $tokens[$separator]->is('{') ? $depth + 1 : $depth;
            } elseif ($token->is([ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
                $depth++;
            } elseif ($token->is(ord('}'))) {
                $depth--;
                if ($depth < $namespaceDepth) {
                    $aliases = [];
                    $namespaceDepth = $depth;
                }
            } elseif ($token->is(T_USE) && $depth === $namespaceDepth && ! $tokens[$index + 1]->is('(')) {
                foreach ($this->readImports($tokens, $index) as $import) {
                    $references[] = $import['name'];
                    if ($import['alias'] !== null) {
                        $aliases[strtolower($import['alias'])] = $import['name'];
                    }
                }
            } elseif ($token->is(T_NAME_QUALIFIED)) {
                [$prefix, $suffix] = explode('\\', $token->text, 2);
                $namespace = $aliases[strtolower($prefix)] ?? null;
                $references[] = $namespace === null ? $token->text : $namespace.'\\'.$suffix;
            } elseif ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $references[] = ltrim($token->text, '\\');
            }
        }

        $matches = [];
        foreach ($references as $name) {
            foreach ($forbiddenNamespaces as $forbiddenNamespace) {
                if (str_starts_with($name, $forbiddenNamespace)) {
                    $matches[$name] = true;
                    break;
                }
            }
        }

        return array_keys($matches);
    }

    /**
     * Read a namespace-level use statement and advance its cursor to its terminator.
     *
     * @param  list<PhpToken>  $tokens  Tokens with whitespace and comments removed.
     * @param  int  $index  Cursor at the use keyword, updated to the end of the import.
     * @return list<array{name: string, alias: string|null}> Imported names and their class or namespace aliases.
     */
    private function readImports(array $tokens, int &$index): array
    {
        $prefix = '';
        $imports = [];
        $index++;
        $classImports = ! $tokens[$index]->is([T_FUNCTION, T_CONST]);
        if (! $classImports) {
            $index++;
        }

        while (! $tokens[$index]->is([';', T_CLOSE_TAG])) {
            if ($tokens[$index]->is([',', '}'])) {
                $index++;

                continue;
            }

            $classImport = $classImports;
            if ($tokens[$index]->is([T_FUNCTION, T_CONST])) {
                $classImport = false;
                $index++;
            }

            $name = ltrim($tokens[$index++]->text, '\\');
            if ($tokens[$index]->is(T_NS_SEPARATOR)) {
                $prefix = $name.'\\';
                $index += 2;

                continue;
            }

            $parts = explode('\\', $name);
            $alias = end($parts);
            if ($tokens[$index]->is(T_AS)) {
                $alias = $tokens[$index + 1]->text;
                $index += 2;
            }
            $imports[] = ['name' => $prefix.$name, 'alias' => $classImport ? $alias : null];
        }

        return $imports;
    }
}
