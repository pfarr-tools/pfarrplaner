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
 * Sichert die öffentlichen Grenzen des Kalender-Referenzmoduls ab.
 */
class CalendarModuleBoundaryTest extends TestCase
{
    /** @var string Wurzelverzeichnis der Anwendung. */
    private const APPLICATION_PATH = __DIR__.'/../../app';

    public function test_calendar_module_has_no_http_ui_or_rendering_dependencies(): void
    {
        self::assertSame([], $this->findReferences(
            ['Calendar'],
            [
                'App\\Http\\',
                'App\\Reports\\',
                'App\\Documents\\',
                'App\\UI\\',
                'App\\HomeScreen\\',
                'App\\HomeScreens\\',
                'App\\Console\\',
            ],
        ));
    }

    public function test_calendar_data_and_enums_are_free_of_eloquent_and_caldav_dependencies(): void
    {
        self::assertSame([], $this->findReferences(
            ['Calendar/Data', 'Calendar/Enums'],
            [
                'App\\Models\\',
                'Illuminate\\Database\\',
                'Sabre\\',
                'App\\DAV\\',
            ],
        ));
    }

    /**
     * @param  list<string>  $directories  Zu prüfende Verzeichnisse unter app/.
     * @param  list<string>  $forbidden  Verbotene Namespace-Präfixe.
     * @return list<string> Gefundene Verstöße.
     */
    private function findReferences(array $directories, array $forbidden): array
    {
        $violations = [];
        foreach ($directories as $directory) {
            $path = self::APPLICATION_PATH.'/'.$directory;
            if (! is_dir($path)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path));
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $source = file_get_contents($file->getPathname());
                if (! is_string($source)) {
                    continue;
                }
                foreach ($this->importedNames($source) as $name) {
                    foreach ($forbidden as $prefix) {
                        if (str_starts_with($name, $prefix)) {
                            $relative = substr($file->getPathname(), strlen(self::APPLICATION_PATH) + 1);
                            $violations[] = $relative.' references '.$name;
                        }
                    }
                }
            }
        }
        sort($violations);

        return array_values(array_unique($violations));
    }

    /**
     * @return list<string> Importierte und vollqualifizierte Klassennamen.
     */
    private function importedNames(string $source): array
    {
        $names = [];
        $tokens = PhpToken::tokenize($source, TOKEN_PARSE);
        /** @var array<int, PhpToken> $tokens */
        $tokens = array_values(array_filter(
            $tokens,
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        foreach ($tokens as $index => $token) {
            if ($token->is(T_USE) && isset($tokens[$index + 1]) && ! $tokens[$index + 1]->is('(')) {
                $next = $tokens[$index + 1] ?? null;
                if ($next === null) {
                    continue;
                }
                if ($next->is(T_NAME_QUALIFIED) || $next->is(T_NAME_FULLY_QUALIFIED)) {
                    $names[] = ltrim($next->text, '\\');
                }

                continue;
            }
            if ($token->is(T_NAME_FULLY_QUALIFIED)) {
                $names[] = ltrim($token->text, '\\');
            }
        }

        return $names;
    }
}
