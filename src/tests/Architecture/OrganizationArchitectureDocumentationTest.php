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

/**
 * Sichert die abgeschlossenen Entscheidungen und den Umsetzungsstand von ADR 001 ab.
 */
class OrganizationArchitectureDocumentationTest extends TestCase
{
    /**
     * Liest die ADR 001 aus dem Technikhandbuch.
     */
    private function adr(): string
    {
        $path = dirname(__DIR__, 3).'/docs/manual/technikhandbuch/adr/001-organisationsmodell.md';
        self::assertFileExists($path);
        $contents = file_get_contents($path);
        self::assertIsString($contents);

        return $contents;
    }

    /**
     * Liest die Architekturseite des Technikhandbuchs.
     */
    private function architecture(): string
    {
        $path = dirname(__DIR__, 3).'/docs/manual/technikhandbuch/architektur.md';
        self::assertFileExists($path);
        $contents = file_get_contents($path);
        self::assertIsString($contents);

        return $contents;
    }

    /**
     * Prüft, dass ADR 001 abgenommen ist und keine Kernentscheidung vertagt.
     */
    public function test_adr_is_accepted_and_has_no_deferred_core_decisions(): void
    {
        $adr = $this->adr();

        self::assertStringContainsString('Status: Angenommen und abgenommen', $adr);
        self::assertStringNotContainsString('(Konzept)', $adr);
        self::assertStringNotContainsString('Folge-ADR', $adr);
        self::assertMatchesRegularExpression('/keine\s+offenen\s+Kernentscheidungen/u', $adr);
        self::assertStringContainsString('## Abnahme der Konzept-Checkliste', $adr);
    }

    /**
     * Prüft die verbindliche Entscheidung zu Gebäuden, Räumen, Bezirk und Pfarramt.
     */
    public function test_adr_decides_buildings_rooms_and_district_parish_separation(): void
    {
        $adr = $this->adr();

        foreach (['buildings', 'building_organization', 'building_id', 'district_parish', 'street_ranges'] as $token) {
            self::assertStringContainsString($token, $adr, 'ADR 001 fehlt die Entscheidung zu '.$token);
        }

        self::assertStringContainsString('nicht zusammengeführt', $adr);
        self::assertStringContainsString('separate `rooms`-Tabelle wird nicht', $adr);
    }

    /**
     * Prüft die vollständige Inventur von Bestand, Integrationen und Pfaden.
     */
    public function test_adr_inventories_models_integrations_and_write_read_paths(): void
    {
        $adr = $this->adr();

        foreach ([
            'City',
            'Parish',
            'Location',
            'Pool',
            'Poolmaster',
            'AdChannel',
            'KonfiApp',
            'CommuniApp',
            'YouTube',
            'Google',
            'CalendarConnection',
            'CalendarDefinition',
            'Schreibpfade',
            'Lesepfade',
            'OrganizationBackfillService',
            'OrganizationService::merge',
            'organizationIds',
            '#336',
            '#337',
            'Kompatibilität',
            'Berechtigungen',
            'Octane',
            'Horizon',
        ] as $token) {
            self::assertStringContainsString($token, $adr, 'ADR 001 fehlt der Bestandteil '.$token);
        }
    }

    /**
     * Prüft, dass der dokumentierte Schattenbestand zum aktuellen Schema passt.
     */
    public function test_adr_documents_implemented_shadow_schema_accurately(): void
    {
        $adr = $this->adr();
        $migrationPath = dirname(__DIR__, 2).'/database/migrations/2026_12_31_050000_create_organizations_and_temporal_assignments.php';
        $migration = file_get_contents($migrationPath);
        self::assertIsString($migration);

        foreach ([
            'organizations',
            'organization_relations',
            'districts',
            'district_organization',
            'organization_user',
            'district_user',
        ] as $table) {
            self::assertStringContainsString("Schema::create('".$table.'\'', $migration);
            self::assertStringContainsString($table, $adr);
        }

        foreach ([
            'legacy_city_id',
            'legacy_parish_id',
            'successor_organization_id',
            'relation_type',
            'valid_from',
            'valid_to',
        ] as $column) {
            self::assertStringContainsString("'".$column."'", $migration);
            self::assertStringContainsString($column, $adr);
        }

        self::assertStringContainsString('**Nicht umgesetzt**', $adr);
        self::assertStringContainsString('`locations.organization_id`/`building_id`', $adr);
    }

    /**
     * Prüft, dass das Technikhandbuch auf ADR 001 verweist und den Stand wiedergibt.
     */
    public function test_technical_manual_links_adr_and_reflects_implemented_state(): void
    {
        $architecture = $this->architecture();
        $indexPath = dirname(__DIR__, 3).'/docs/manual/technikhandbuch/index.md';
        $index = file_get_contents($indexPath);
        self::assertIsString($index);

        self::assertStringContainsString('adr/001-organisationsmodell.md', $index);
        self::assertStringContainsString('ADR 001', $architecture);
        self::assertStringContainsString('adr/001-organisationsmodell.md', $architecture);
        self::assertStringContainsString('organization_relations', $architecture);
        self::assertStringContainsString('OrganizationBackfillService', $architecture);
        self::assertStringContainsString('OrganizationService::merge()', $architecture);
        self::assertStringContainsString('organizationIds', $architecture);
        self::assertStringContainsString('district_parish', $architecture);
        self::assertStringContainsString(
            'tests/Architecture/OrganizationArchitectureDocumentationTest.php',
            $architecture
        );
    }
}
