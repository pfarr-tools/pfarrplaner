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

namespace Tests\Unit\Database;

use PHPUnit\Framework\TestCase;

/**
 * Prüft die Dateikonventionen aller Produktionsmigrationen.
 */
class MigrationConventionsTest extends TestCase
{
    /** @var string[] Historic file names that predate the timestamp convention. */
    private const LEGACY_FILE_NAMES = [
        '2022-02_03_174900_alter_absences.php',
        '2022_02_11143900_add_birth_related_fields_to_baptisms.php',
    ];

    /** @var array<string, string> Duplicate timestamps with their documented reason. */
    private const DOCUMENTED_DUPLICATE_TIMESTAMPS = [
        '2022_11_17_150000_a' => 'Zwei fachlich getrennte Schemaänderungen desselben Tages.',
        '2026_11_17_000000_c' => 'Passkeys und Passwort-Login-Links wurden gemeinsam eingeführt.',
    ];

    /**
     * Liefert den Pfad zum Migrationsverzeichnis.
     *
     * @return string migrationsverzeichnis der Anwendung.
     */
    private function migrationDirectory(): string
    {
        return dirname(__DIR__, 3).'/database/migrations';
    }

    /**
     * Liefert alle Migrationsdateien als Dateiname.
     *
     * @return list<string> Dateinamen aller Migrationen.
     */
    private function migrationFiles(): array
    {
        return array_map('basename', glob($this->migrationDirectory().'/*.php') ?: []);
    }

    /**
     * Neue Migrationen folgen dem Zeitstempel-Schema aus AGENTS.md.
     */
    public function test_migration_file_names_follow_the_timestamp_convention(): void
    {
        $unexpected = array_values(array_filter(
            $this->migrationFiles(),
            static fn (string $file): bool => preg_match('/^\d{4}_\d{2}_\d{2}_\d{6}_[a-z0-9_]+\.php$/', $file) !== 1
                && ! in_array($file, self::LEGACY_FILE_NAMES, true)
        ));

        $this->assertSame([], $unexpected, 'Neue Migrationen benötigen einen gültigen Zeitstempel im Dateinamen.');
    }

    /**
     * Zeitstempel sind eindeutig, damit die Reihenfolge der Migrationen feststeht.
     */
    public function test_migration_timestamps_are_unique(): void
    {
        $counts = array_count_values(array_map(
            static fn (string $file): string => substr($file, 0, 19),
            $this->migrationFiles()
        ));

        $duplicates = array_keys(array_filter(
            $counts,
            static fn (int $count): bool => $count > 1
        ));

        $undocumented = array_values(array_diff($duplicates, array_keys(self::DOCUMENTED_DUPLICATE_TIMESTAMPS)));

        $this->assertSame([], $undocumented, 'Doppelte Zeitstempel müssen dokumentiert oder aufgelöst werden.');
    }

    /**
     * Jede Migration definiert up() und down().
     */
    public function test_every_migration_defines_up_and_down(): void
    {
        $incomplete = [];

        foreach ($this->migrationFiles() as $file) {
            $source = file_get_contents($this->migrationDirectory().'/'.$file);
            if (! is_string($source)) {
                $incomplete[] = $file;

                continue;
            }

            if (preg_match('/function\s+up\s*\(/', $source) !== 1
                || preg_match('/function\s+down\s*\(/', $source) !== 1
            ) {
                $incomplete[] = $file;
            }
        }

        $this->assertSame([], $incomplete, 'Jede Migration benötigt eine up()- und eine down()-Methode.');
    }
}
