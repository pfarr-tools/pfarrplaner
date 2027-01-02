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
 * Sichert die Integritätsgarantien der neuen und der gehärteten Legacy-Tabellen ab.
 */
class DatabaseSchemaContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Neue Architekturtabellen und ihre Unique-Schlüssel müssen vorhanden sein.
     */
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
            'organizations',
            'organization_relations',
            'districts',
            'district_organization',
            'organization_user',
            'district_user',
            'document_artifacts',
            'publications',
            'calendar_dav_sync_snapshots',
            'domain_history_entries',
            'offering_settlements',
            'offering_settlement_corrections',
            'funeral_availabilities',
            'oauth_clients',
            'oauth_authorization_codes',
            'oauth_access_tokens',
            'oauth_refresh_tokens',
            'graphql_document_download_grants',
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
        self::assertTrue($this->hasUniqueIndex('calendar_definitions', ['uuid']));
        self::assertTrue($this->hasUniqueIndex('calendar_sync_tokens', ['token']));
        self::assertTrue($this->hasUniqueIndex('outbox_messages', ['deduplication_key']));
        self::assertTrue($this->hasUniqueIndex('calendar_holiday_coverages', ['state', 'year', 'kind']));
        self::assertTrue($this->hasUniqueIndex('public_holidays', ['state', 'date', 'name']));
        self::assertTrue($this->hasUniqueIndex('organizations', ['uuid']));
        self::assertTrue($this->hasUniqueIndex('organizations', ['legacy_city_id']));
        self::assertTrue(
            $this->hasUniqueIndex('organization_user', ['organization_id', 'user_id', 'role', 'valid_from'])
        );
        self::assertTrue(
            $this->hasUniqueIndex('district_user', ['district_id', 'user_id', 'role', 'valid_from'])
        );
        self::assertTrue(
            $this->hasUniqueIndex('district_organization', ['district_id', 'organization_id', 'role', 'valid_from'])
        );
        self::assertTrue($this->hasUniqueIndex('document_artifacts', ['uuid']));
        self::assertTrue($this->hasUniqueIndex('document_artifacts', ['path']));
        self::assertTrue($this->hasUniqueIndex('publications', ['uuid']));
        self::assertTrue($this->hasUniqueIndex('publications', ['deduplication_key']));
        self::assertTrue($this->hasUniqueIndex('calendar_dav_sync_snapshots', ['token']));
        self::assertTrue($this->hasUniqueIndex('offering_settlements', ['service_id', 'revision']));
        self::assertTrue($this->hasUniqueIndex('funeral_availabilities', ['absence_id', 'date']));
        self::assertTrue($this->hasUniqueIndex('oauth_clients', ['client_id']));
        self::assertTrue($this->hasUniqueIndex('oauth_authorization_codes', ['code_hash']));
        self::assertTrue($this->hasUniqueIndex('oauth_access_tokens', ['token_hash']));
        self::assertTrue($this->hasUniqueIndex('oauth_refresh_tokens', ['token_hash']));
        self::assertTrue($this->hasUniqueIndex('graphql_document_download_grants', ['token_hash']));
        self::assertTrue(Schema::hasColumn('oauth_access_tokens', 'family_id'));
        self::assertTrue($this->hasIndex('oauth_access_tokens', ['family_id']));
        self::assertTrue(Schema::hasColumn('oauth_clients', 'redirect_uris'));
        self::assertFalse(Schema::hasTable('days'));
        self::assertFalse(Schema::hasTable('city_day'));
        self::assertFalse(Schema::hasColumn('services', 'day_id'));
    }

    /**
     * Alle Legacy-Pivots und Relationstabellen besitzen eindeutige Schlüssel.
     */
    public function test_legacy_pivots_have_unique_constraints(): void
    {
        foreach ($this->legacyUniqueConstraints() as $table => $columns) {
            self::assertTrue(
                $this->hasUniqueIndex($table, $columns),
                'Fehlender Unique-Index: '.$table.' ('.implode(', ', $columns).')'
            );
        }
    }

    /**
     * Alle Legacy-Pivots löschen abhängige Zuordnungen kaskadierend mit.
     */
    public function test_legacy_relations_have_cascading_foreign_keys(): void
    {
        foreach ($this->legacyForeignKeys() as $table => $definitions) {
            foreach ($definitions as $column => $foreignTable) {
                self::assertTrue(
                    $this->hasCascadeForeignKey($table, [$column], $foreignTable),
                    'Fehlender kaskadierender Fremdschlüssel: '.$table.'.'.$column.' -> '.$foreignTable
                );
            }
        }
    }

    /**
     * Die neuen Kalender-Pivots und Organisationszuordnungen kaskadieren ebenfalls.
     */
    public function test_new_architecture_relations_have_cascading_foreign_keys(): void
    {
        foreach ([
            ['calendar_entry_user', ['calendar_entry_id'], 'calendar_entries'],
            ['calendar_entry_user', ['user_id'], 'users'],
            ['calendar_entry_city', ['calendar_entry_id'], 'calendar_entries'],
            ['calendar_entry_city', ['city_id'], 'cities'],
            ['calendar_entry_location', ['calendar_entry_id'], 'calendar_entries'],
            ['calendar_entry_location', ['location_id'], 'locations'],
            ['calendar_entry_tag', ['calendar_entry_id'], 'calendar_entries'],
            ['calendar_entry_tag', ['tag_id'], 'tags'],
            ['organization_user', ['organization_id'], 'organizations'],
            ['organization_user', ['user_id'], 'users'],
            ['district_user', ['district_id'], 'districts'],
            ['district_user', ['user_id'], 'users'],
            ['district_organization', ['district_id'], 'districts'],
            ['district_organization', ['organization_id'], 'organizations'],
            ['organization_relations', ['parent_organization_id'], 'organizations'],
            ['organization_relations', ['child_organization_id'], 'organizations'],
            ['funeral_availabilities', ['absence_id'], 'absences'],
            ['service_recurrence_exceptions', ['service_id'], 'services'],
            ['oauth_authorization_codes', ['oauth_client_id'], 'oauth_clients'],
            ['oauth_authorization_codes', ['user_id'], 'users'],
            ['oauth_access_tokens', ['oauth_client_id'], 'oauth_clients'],
            ['oauth_access_tokens', ['user_id'], 'users'],
            ['oauth_refresh_tokens', ['oauth_client_id'], 'oauth_clients'],
            ['oauth_refresh_tokens', ['user_id'], 'users'],
            ['graphql_document_download_grants', ['document_artifact_id'], 'document_artifacts'],
        ] as [$table, $columns, $foreignTable]) {
            self::assertTrue(
                $this->hasCascadeForeignKey($table, $columns, $foreignTable),
                'Fehlender kaskadierender Fremdschlüssel: '.$table.' -> '.$foreignTable
            );
        }
    }

    /**
     * OAuth- und Downloadtabellen besitzen die erwarteten Fremdschlüsselaktionen und Indizes.
     */
    public function test_oauth_and_download_foreign_keys_and_indexes(): void
    {
        foreach ([
            ['oauth_clients', ['organization_id'], 'organizations', 'set null'],
            ['oauth_clients', ['created_by_user_id'], 'users', 'set null'],
            ['oauth_access_tokens', ['organization_id'], 'organizations', 'set null'],
            ['graphql_document_download_grants', ['user_id'], 'users', 'set null'],
            ['graphql_document_download_grants', ['oauth_client_id'], 'oauth_clients', 'set null'],
            ['graphql_document_download_grants', ['organization_id'], 'organizations', 'set null'],
        ] as [$table, $columns, $foreignTable, $action]) {
            self::assertTrue(
                $this->hasForeignKeyAction($table, $columns, $foreignTable, $action),
                'Fehlender Fremdschlüssel: '.$table.'.'.implode(',', $columns).' -> '.$foreignTable,
            );
        }
        self::assertTrue($this->hasIndex('oauth_clients', ['organization_id', 'active']));
        self::assertTrue($this->hasIndex('oauth_authorization_codes', ['oauth_client_id', 'expires_at']));
        self::assertTrue($this->hasIndex('oauth_access_tokens', ['oauth_client_id', 'expires_at']));
        self::assertTrue($this->hasIndex('oauth_access_tokens', ['user_id', 'expires_at']));
        self::assertTrue($this->hasIndex('oauth_refresh_tokens', ['oauth_client_id', 'family_id']));
        self::assertTrue($this->hasIndex('oauth_refresh_tokens', ['user_id', 'expires_at']));
        self::assertTrue($this->hasIndex('graphql_document_download_grants', ['document_artifact_id', 'expires_at']));
        self::assertTrue($this->hasIndex('graphql_document_download_grants', ['user_id', 'expires_at']));
    }

    /**
     * Polymorphe Lookups von Anhängen und Kommentaren sind indexiert.
     */
    public function test_morph_tables_have_lookup_indexes(): void
    {
        self::assertTrue($this->hasIndex('attachments', ['attachable_type', 'attachable_id']));
        self::assertTrue($this->hasIndex('comments', ['commentable_type', 'commentable_id']));
    }

    /**
     * Liefert die erwarteten eindeutigen Schlüssel der Legacy-Tabellen.
     *
     * @return array<string, list<string>> Tabelle zu Schlüsselspalten.
     */
    private function legacyUniqueConstraints(): array
    {
        return [
            'city_user' => ['city_id', 'user_id'],
            'parish_user' => ['parish_id', 'user_id'],
            'pool_user' => ['pool_id', 'user_id'],
            'pool_user_visibility' => ['user_id', 'pool_id'],
            'city_pool' => ['city_id', 'pool_id'],
            'calendar_connection_city' => ['calendar_connection_id', 'city_id'],
            'city_service' => ['city_id', 'service_id'],
            'team_user' => ['team_id', 'user_id'],
            'absence_user' => ['absence_id', 'user_id'],
            'replacement_user' => ['replacement_id', 'user_id'],
            'service_service_group' => ['service_id', 'service_group_id'],
            'service_tag' => ['service_id', 'tag_id'],
            'service_user' => ['service_id', 'user_id', 'category'],
            'user_approver' => ['user_id', 'approver_id'],
            'user_home' => ['user_id', 'city_id'],
            'user_scopes' => ['user_id', 'city_id'],
            'user_user' => ['user_id', 'related_user_id', 'relation'],
            'song_songbook' => ['song_id', 'songbook_id'],
            'subscriptions' => ['user_id', 'city_id'],
            'user_settings' => ['user_id', 'key'],
        ];
    }

    /**
     * Liefert die erwarteten kaskadierenden Fremdschlüssel der Legacy-Tabellen.
     *
     * @return array<string, array<string, string>> Tabelle zu Spalte und Zieltabelle.
     */
    private function legacyForeignKeys(): array
    {
        return [
            'city_user' => ['city_id' => 'cities', 'user_id' => 'users'],
            'parish_user' => ['parish_id' => 'parishes', 'user_id' => 'users'],
            'pool_user' => ['pool_id' => 'pools', 'user_id' => 'users'],
            'pool_user_visibility' => ['user_id' => 'users', 'pool_id' => 'pools'],
            'city_pool' => ['city_id' => 'cities', 'pool_id' => 'pools'],
            'calendar_connection_city' => [
                'calendar_connection_id' => 'calendar_connections',
                'city_id' => 'cities',
            ],
            'city_service' => ['city_id' => 'cities', 'service_id' => 'services'],
            'team_user' => ['team_id' => 'teams', 'user_id' => 'users'],
            'absence_user' => ['absence_id' => 'absences', 'user_id' => 'users'],
            'approvals' => ['absence_id' => 'absences', 'user_id' => 'users'],
            'replacement_user' => ['replacement_id' => 'replacements', 'user_id' => 'users'],
            'service_service_group' => [
                'service_id' => 'services',
                'service_group_id' => 'service_groups',
            ],
            'service_tag' => ['service_id' => 'services', 'tag_id' => 'tags'],
            'service_user' => ['service_id' => 'services', 'user_id' => 'users'],
            'user_approver' => ['user_id' => 'users', 'approver_id' => 'users'],
            'user_home' => ['user_id' => 'users', 'city_id' => 'cities'],
            'user_scopes' => ['user_id' => 'users', 'city_id' => 'cities'],
            'user_user' => ['user_id' => 'users', 'related_user_id' => 'users'],
            'song_songbook' => ['song_id' => 'songs', 'songbook_id' => 'songbooks'],
            'subscriptions' => ['user_id' => 'users', 'city_id' => 'cities'],
            'user_settings' => ['user_id' => 'users'],
            'comments' => ['user_id' => 'users'],
            'calendar_connection_entries' => ['calendar_connection_id' => 'calendar_connections', 'service_id' => 'services'],
            'ad_channels' => ['city_id' => 'cities'],
            'liturgy_blocks' => ['service_id' => 'services'],
            'liturgy_items' => ['liturgy_block_id' => 'liturgy_blocks'],
        ];
    }

    /**
     * Prüft das Vorhandensein eines Unique-Index mit exakt diesen Spalten.
     *
     * @param  string  $table  Tabellenname.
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

    /**
     * Prüft das Vorhandensein eines beliebigen Index mit exakt diesen Spalten.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Erwartete Spalten in Reihenfolge.
     */
    private function hasIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            $indexColumns = $index['columns'] ?? [];
            if (is_array($indexColumns) && $indexColumns === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft einen kaskadierenden Fremdschlüssel auf die Zielspalte `id`.
     *
     * @param  string  $table  Tabelle mit dem Fremdschlüssel.
     * @param  list<string>  $columns  Fremdschlüsselspalten.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     */
    private function hasCascadeForeignKey(string $table, array $columns, string $foreignTable): bool
    {
        return $this->hasForeignKeyAction($table, $columns, $foreignTable, 'cascade');
    }

    /**
     * Prüft einen Fremdschlüssel mit der erwarteten Löschaktion auf die Zielspalte `id`.
     *
     * @param  string  $table  Tabelle mit dem Fremdschlüssel.
     * @param  list<string>  $columns  Fremdschlüsselspalten.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     * @param  string  $onDelete  Erwartete Löschaktion in Kleinschreibung.
     */
    private function hasForeignKeyAction(string $table, array $columns, string $foreignTable, string $onDelete): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $foreignColumns = $foreignKey['foreign_columns'] ?? [];
            $actual = $foreignKey['on_delete'] ?? null;
            if (($foreignKey['columns'] ?? []) === $columns
                && ($foreignKey['foreign_table'] ?? null) === $foreignTable
                && $foreignColumns === ['id']
                && is_string($actual)
                && strtolower($actual) === $onDelete) {
                return true;
            }
        }

        return false;
    }
}
