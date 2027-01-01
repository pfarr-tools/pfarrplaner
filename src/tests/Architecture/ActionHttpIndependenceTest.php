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

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * Sichert die HTTP-Unabhängigkeit der fachlichen Aktionen ab.
 */
class ActionHttpIndependenceTest extends TestCase
{
    /**
     * Aktionen enthalten weder Weiterleitungen noch Flash-Meldungen oder HTTP-Zugriffe.
     */
    public function test_actions_are_free_of_http_and_presentation_concerns(): void
    {
        $forbidden = [
            'redirectTo',
            '->messages',
            'Inertia::',
            'Illuminate\\Http',
            'App\\Http',
            'Auth::',
        ];
        $forbiddenFunctions = [
            'redirect',
            'route',
            'request',
            'response',
            'abort',
            'url',
            'back',
            'session',
        ];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(app_path('Actions'), FilesystemIterator::SKIP_DOTS),
        );
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            foreach ($forbidden as $needle) {
                self::assertStringNotContainsString(
                    $needle,
                    $source,
                    $file->getPathname().' enthält HTTP-/Präsentationslogik: '.$needle,
                );
            }
            foreach ($forbiddenFunctions as $function) {
                self::assertSame(
                    0,
                    preg_match('/(?<![A-Za-z0-9_])'.preg_quote($function, '/').'\s*\(/', $source),
                    $file->getPathname().' ruft HTTP-Helfer '.$function.'() auf.',
                );
            }
        }
    }

    /**
     * Auch die Skeleton-Vorlagen erzeugen HTTP-freie Aktionen.
     */
    public function test_skeleton_action_stubs_do_not_generate_http_logic(): void
    {
        foreach (glob(app_path('Console/Commands/Skeleton/stubs/actions.*.stub')) ?: [] as $stub) {
            $source = (string) file_get_contents($stub);
            self::assertStringNotContainsString('redirectTo', $source, $stub);
            self::assertStringNotContainsString('messages', $source, $stub);
            self::assertStringNotContainsString('route(', $source, $stub);
        }
    }
}
