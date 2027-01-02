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

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

/**
 * Minimaler Vertrag der geprüften, vorwärtsgerichteten Migrationsklassen.
 */
interface ForwardOnlyMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}

/**
 * Prüft das Ergebnis der vollständigen Migrationskette und dokumentierte Vorwärtsmigrationen.
 */
class MigrationIntegrityTest extends TestCase
{
    /** @var string[] Tabellen, die nach der vollständigen Migration vorhanden sein müssen. */
    private const CORE_TABLES = [
        'users',
        'cities',
        'services',
        'roles',
        'permissions',
        'passkeys',
        'sermons',
        'bookings',
        'offering_settlements',
        'liturgy_items',
    ];

    /** @var string[] Vorwärtsgerichtete Migrationen mit dokumentiertem Rollback-Pfad. */
    private const FORWARD_ONLY_MIGRATIONS = [
        '2026_11_15_185650_add_two_factor_columns_to_users_table.php',
        '2026_11_16_000001_add_two_factor_recovery_state_and_audit_table.php',
        '2026_11_16_000002_add_two_factor_recovery_attempt_tracking_to_users.php',
        '2026_11_22_000001_hash_legacy_user_api_tokens.php',
        '2027_01_02_000000_backfill_legacy_recurrence_exceptions.php',
    ];

    /**
     * Die vollständige Migrationskette erzeugt die zentralen Fachtabellen.
     */
    public function test_migration_chain_creates_core_tables(): void
    {
        foreach (self::CORE_TABLES as $table) {
            $this->assertTrue(Schema::hasTable($table), 'Fehlende Tabelle: '.$table);
        }
    }

    /**
     * Vorwärtsgerichtete Migrationen lehnen einen automatischen Rollback ab.
     */
    public function test_forward_only_migrations_reject_rollback(): void
    {
        foreach (self::FORWARD_ONLY_MIGRATIONS as $file) {
            /** @var ForwardOnlyMigrationLifecycle $migration Aus der Datei geladene Migrationsklasse. */
            $migration = require database_path('migrations/'.$file);

            try {
                $migration->down();
                $this->fail('Vorwärtsgerichtete Migration erlaubt einen Rollback: '.$file);
            } catch (LogicException $exception) {
                $this->assertMatchesRegularExpression(
                    '/vorwärtsgerichtet|nicht rückwärts migrierbar/',
                    $exception->getMessage()
                );
            }
        }
    }
}
