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

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Sichert die Integritätsgarantien der neuen Architektur-Tabellen ab.
 */
class DatabaseSchemaContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_architecture_tables_and_unique_constraints_exist(): void
    {
        foreach ([
            'calendar_entries',
            'calendar_entry_user',
            'calendar_entry_city',
            'calendar_entry_location',
            'calendar_entry_tag',
            'calendar_definitions',
            'calendar_entry_changes',
            'calendar_sync_tokens',
            'outbox_messages',
            'school_holiday_periods',
            'public_holidays',
            'calendar_holiday_coverages',
            'service_recurrence_exceptions',
        ] as $table) {
            self::assertTrue(Schema::hasTable($table), 'Fehlende Tabelle: '.$table);
        }

        self::assertTrue($this->hasUniqueIndex('calendar_entries', ['uuid']));
        self::assertTrue($this->hasUniqueIndex('calendar_entries', ['source_type', 'source_id', 'source_key']));
        self::assertTrue($this->hasUniqueIndex('calendar_entry_user', ['calendar_entry_id', 'user_id', 'role']));
        self::assertTrue($this->hasUniqueIndex('calendar_entry_city', ['calendar_entry_id', 'city_id']));
        self::assertTrue($this->hasUniqueIndex('calendar_entry_location', ['calendar_entry_id', 'location_id']));
        self::assertTrue($this->hasUniqueIndex('calendar_entry_tag', ['calendar_entry_id', 'tag_id']));
        self::assertTrue($this->hasUniqueIndex('calendar_definitions', ['owner_id', 'slug']));
        self::assertTrue($this->hasUniqueIndex('calendar_sync_tokens', ['token']));
        self::assertTrue($this->hasUniqueIndex('outbox_messages', ['deduplication_key']));
        self::assertTrue($this->hasUniqueIndex('calendar_holiday_coverages', ['state', 'year', 'kind']));
        self::assertFalse(Schema::hasTable('days'));
        self::assertFalse(Schema::hasTable('city_day'));
        self::assertFalse(Schema::hasColumn('services', 'day_id'));
    }

    /**
     * @param  list<string>  $columns  Erwartete Spalten in Reihenfolge.
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            $indexColumns = $index['columns'] ?? [];
            if (($index['unique'] ?? false) === true && is_array($indexColumns) && $indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }
}
