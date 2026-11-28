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
     * Extract fully qualified PHP names that match the forbidden prefixes.
     *
     * @param  string  $source  PHP source to inspect.
     * @param  list<string>  $forbiddenNamespaces  Namespace prefixes to reject.
     * @return list<string> Unique matching names in source order.
     */
    private function findForbiddenNames(string $source, array $forbiddenNamespaces): array
    {
        $matches = [];
        $nameTokenTypes = [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];

        foreach (token_get_all($source) as $token) {
            if (! is_array($token) || ! in_array($token[0], $nameTokenTypes, true)) {
                continue;
            }

            $name = ltrim($token[1], '\\');
            foreach ($forbiddenNamespaces as $forbiddenNamespace) {
                if (str_starts_with($name, $forbiddenNamespace)) {
                    $matches[$name] = true;
                    break;
                }
            }
        }

        return array_keys($matches);
    }
}
