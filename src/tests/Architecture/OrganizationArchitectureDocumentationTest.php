<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <christoph@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 */

namespace Tests\Architecture;

use App\Console\Commands\TestCommand;
use App\Http\Controllers\CalendarConnectionController;
use App\Integrations\Youtube\YoutubeIntegration;
use App\Models\District;
use App\Models\Organization;
use App\Models\Places\City;
use App\Policies\ParishPolicy;
use App\Policies\ServicePolicy;
use App\Policies\StreetRangePolicy;
use App\Services\OrganizationBackfillService;
use App\Services\OrganizationService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Sichert die abgeschlossenen Entscheidungen und die Code-/Dokumentkonsistenz von ADR 001 ab.
 */
class OrganizationArchitectureDocumentationTest extends TestCase
{
    /**
     * Liest die ADR 001 aus dem Technikhandbuch.
     */
    private function adr(): string
    {
        return $this->readDocument('adr/001-organisationsmodell.md');
    }

    /**
     * Liest die Architekturseite des Technikhandbuchs.
     */
    private function architecture(): string
    {
        return $this->readDocument('architektur.md');
    }

    /**
     * Liest eine Datei aus dem Technikhandbuch.
     */
    private function readDocument(string $relativePath): string
    {
        $path = dirname(__DIR__, 3).'/docs/manual/technikhandbuch/'.$relativePath;
        self::assertFileExists($path);
        $contents = file_get_contents($path);
        self::assertIsString($contents);

        return $contents;
    }

    /**
     * Liest eine Anwendungsdatei relativ zu app/.
     */
    private function appSource(string $relativePath): string
    {
        $path = dirname(__DIR__, 2).'/app/'.$relativePath;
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
     * Prüft die verbindlichen Kernentscheidungen zu Gebäuden, Bezirk/Pfarramt, Integrationen und Rollen.
     */
    public function test_adr_decides_buildings_district_roles_integrations_and_address_history(): void
    {
        $adr = $this->adr();

        foreach ([
            'buildings',
            'building_revisions',
            'building_organization',
            'district_parish',
            'street_ranges',
            'organization_integrations',
            'calendar_connection_organization',
            'calendar_entry_organization',
            'filters.organizations',
            'district_user.role = deputy',
            'organization_user.role = editor',
            'organization_user.role = admin',
            'Fusionssemantik',
        ] as $token) {
            self::assertStringContainsString($token, $adr, 'ADR 001 fehlt die Festlegung zu '.$token);
        }

        self::assertStringContainsString('nicht zusammengeführt', $adr);
        self::assertStringContainsString('separate `rooms`-Tabelle wird nicht', $adr);
        self::assertStringContainsString('kein** `location_id`', $adr);
        self::assertStringContainsString('**Adresshistorie:**', $adr);
        self::assertStringContainsString('nicht verschlüsselt', $adr);
        self::assertStringContainsString('Phase E', $adr);
    }

    /**
     * Prüft, dass der dokumentierte Schattenbestand exakt zur Migration und den Modellen passt.
     */
    public function test_documented_shadow_schema_matches_migration_and_models(): void
    {
        $migration = file_get_contents(
            dirname(__DIR__, 2).'/database/migrations/2026_12_31_050000_create_organizations_and_temporal_assignments.php'
        );
        self::assertIsString($migration);
        $adr = $this->adr();
        $implemented = $this->adrSection($adr, '## In #336 umgesetzter Stand', '## Fusionssemantik');

        $tables = [
            'organizations' => [
                'id', 'uuid', 'type', 'name', 'legal_name', 'valid_from', 'valid_to',
                'successor_organization_id', 'legacy_city_id',
            ],
            'organization_relations' => [
                'id', 'parent_organization_id', 'child_organization_id', 'relation_type',
                'valid_from', 'valid_to',
            ],
            'districts' => [
                'id', 'uuid', 'type', 'name', 'valid_from', 'valid_to', 'legacy_parish_id',
            ],
            'district_organization' => [
                'id', 'district_id', 'organization_id', 'role', 'valid_from', 'valid_to',
            ],
            'organization_user' => [
                'id', 'organization_id', 'user_id', 'role', 'valid_from', 'valid_to',
            ],
            'district_user' => [
                'id', 'district_id', 'user_id', 'role', 'valid_from', 'valid_to',
            ],
        ];

        foreach ($tables as $table => $columns) {
            self::assertStringContainsString("Schema::create('".$table."'", $migration);
            self::assertStringContainsString('`'.$table.'`', $implemented);
            foreach ($columns as $column) {
                if ($column === 'id') {
                    self::assertStringContainsString('$table->id()', $migration);
                } else {
                    self::assertStringContainsString("'".$column."'", $migration);
                }
                self::assertStringContainsString('`'.$column.'`', $implemented);
            }
        }

        self::assertStringNotContainsString("'status'", $migration);
        self::assertStringContainsString('**Kein `status`-Feld.**', $implemented);
        self::assertFalse((new ReflectionClass(Organization::class))->hasProperty('status'));

        self::assertStringContainsString('Nicht umgesetzt', $implemented);
        self::assertStringContainsString('`locations.organization_id`/`building_id`', $implemented);
        self::assertStringContainsString('district_parish', $implemented);
        self::assertStringContainsString('Kalenderspeicherung', $implemented);
    }

    /**
     * Prüft, dass die ADR die tatsächlichen Kalender- und YouTube-Schreibpfade beschreibt.
     */
    public function test_documented_calendar_and_youtube_write_paths_match_code(): void
    {
        $adr = $this->adr();
        self::assertStringContainsString(
            'Es gibt keine eigenen Aktionen, keinen eigenen Controller und keine eigenen Routen für `CalendarDefinition`.',
            $adr
        );

        $calendarController = $this->appSource('Http/Controllers/CalendarConnectionController.php');
        self::assertStringContainsString('CalendarDefinition::query()->create(', $calendarController);
        self::assertStringContainsString('$definition->update([', $calendarController);
        self::assertStringContainsString('->sync($cityMappings)', $calendarController);
        self::assertFalse(is_dir(dirname(__DIR__, 2).'/app/Actions/Calendar'));
        self::assertFalse(class_exists('App\\Http\\Controllers\\CalendarDefinitionController'));
        $this->assertMethodExists(CalendarConnectionController::class, 'store');
        $this->assertMethodExists(CalendarConnectionController::class, 'update');

        $googleController = $this->appSource('Http/Controllers/GoogleApiController.php');
        self::assertStringContainsString(
            "\$city->update(['google_access_token' => \$token['access_token']]);",
            $googleController
        );
        self::assertStringContainsString("'google_auth_code' => \$code,", $googleController);
        self::assertStringContainsString("'google_refresh_token' => \$refreshToken,", $googleController);
        self::assertStringContainsString("'google_refresh_token' => '',", $googleController);

        $this->assertMethodExists(YoutubeIntegration::class, 'refreshAccessToken');
        $refreshMethod = new ReflectionMethod(YoutubeIntegration::class, 'refreshAccessToken');
        $refreshSource = $this->methodSource($refreshMethod);
        self::assertStringNotContainsString('->update(', $refreshSource);
        self::assertStringNotContainsString('->save(', $refreshSource);
        self::assertStringNotContainsString('DB::', $refreshSource);
        self::assertStringContainsString('GoogleApiController', $adr);
        self::assertStringContainsString('schreiben nicht in die Datenbank', $adr);
    }

    /**
     * Prüft, dass Policies den in der ADR genannten Verantwortlichkeiten entsprechen.
     */
    public function test_documented_policy_responsibilities_match_code(): void
    {
        $adr = $this->adr();
        $servicePolicy = $this->appSource('Policies/ServicePolicy.php');
        self::assertStringNotContainsStringIgnoringCase('parish', $servicePolicy);
        self::assertStringContainsString('hasCityPermission', $servicePolicy);
        self::assertFalse((new ReflectionClass(ServicePolicy::class))->hasMethod('parish'));

        $this->assertMethodExists(ParishPolicy::class, 'update');
        $parishPolicy = $this->appSource('Policies/ParishPolicy.php');
        self::assertStringContainsString('adminCities', $parishPolicy);
        self::assertStringContainsString('PERMISSION_PARISH_EDIT', $parishPolicy);

        $this->assertMethodExists(StreetRangePolicy::class, 'update');
        $streetPolicy = $this->appSource('Policies/StreetRangePolicy.php');
        self::assertStringContainsString("\$user->can('update', \$streetRange->parish)", $streetPolicy);

        self::assertStringContainsString(
            '`ServicePolicy` enthält keine Pfarramtsprüfungen',
            $adr
        );
        self::assertStringContainsString('StreetRangePolicy', $adr);
    }

    /**
     * Prüft die Ist-/Soll-Trennung beim Geheimnisschutz gegen City und CityResource.
     */
    public function test_documented_secret_protection_matches_current_hidden_and_resource(): void
    {
        $adr = $this->adr();
        self::assertStringContainsString('`City::$hidden`', $adr);
        self::assertStringContainsString('`CityResource`', $adr);
        self::assertStringContainsString('Verschlüsselung', $adr);
        self::assertStringContainsString('`organization_integrations`', $adr);

        $hidden = (new ReflectionClass(City::class))->getProperty('hidden')->getDefaultValue();
        self::assertIsArray($hidden);
        self::assertContains('google_refresh_token', $hidden);
        self::assertContains('konfiapp_apikey', $hidden);
        self::assertContains('communiapp_token', $hidden);

        $resource = $this->appSource('Http/Resources/CityResource.php');
        self::assertStringNotContainsString("'google_refresh_token' =>", $resource);
        self::assertStringNotContainsString("'konfiapp_apikey' =>", $resource);
        self::assertStringNotContainsString("'communiapp_token' =>", $resource);
    }

    /**
     * Prüft die Rollenmatrix gegen die tatsächlichen Legacy-Berechtigungsabfragen.
     */
    public function test_documented_role_matrix_matches_legacy_permission_semantics(): void
    {
        $adr = $this->adr();
        $userSource = $this->appSource('Models/People/User.php');
        $citySource = $this->appSource('Models/Places/City.php');

        self::assertStringContainsString("wherePivotIn('permission', ['w', 'a'])", $userSource);
        self::assertStringContainsString("wherePivotIn('permission', ['a'])", $userSource);
        self::assertStringContainsString("wherePivotIn('permission', ['w'])", $userSource);
        self::assertStringContainsString("(\$city->pivot->permission == 'a')", $citySource);

        foreach ([
            'city_user.permission',
            'organization_user.role = member',
            'organization_user.role = editor',
            'organization_user.role = admin',
            'district_user.role = member',
            'writableCitiesWithoutAdmin',
            'adminCities',
            'BillBoardReport',
            'Reine Kontakt-/Zuordnungsbeziehung ohne eigenes Zugriffsrecht',
            'Gemeinden des angemeldeten Benutzers',
            'nur der Kontaktdarstellung',
            'kein Zugriffsrecht aus `parish_user`',
        ] as $token) {
            self::assertStringContainsString($token, $adr);
        }

        $backfill = $this->appSource('Services/OrganizationBackfillService.php');
        self::assertStringContainsString("'organization_user', 'organization_id', (int) \$organizationId, (int) \$userId, 'member'", $backfill);
        self::assertStringContainsString("'district_user', 'district_id', \$districtId, (int) \$userId, 'member'", $backfill);
    }

    /**
     * Prüft, dass Bezirks-/Fusions- und Kalenderstrukturen im Bestand korrekt beschrieben sind.
     */
    public function test_documented_existing_calendar_structure_matches_migrations(): void
    {
        $adr = $this->adr();
        $connectionMigration = file_get_contents(
            dirname(__DIR__, 2).'/database/migrations/2021_08_10_074057_alter_calendar_connections.php'
        );
        $entryMigration = file_get_contents(
            dirname(__DIR__, 2).'/database/migrations/2026_12_31_010000_create_calendar_entries_table.php'
        );
        self::assertIsString($connectionMigration);
        self::assertIsString($entryMigration);

        foreach (['calendar_connection_city', 'calendar_connection_id', 'city_id', 'connection_type'] as $token) {
            self::assertStringContainsString($token, $connectionMigration);
            self::assertStringContainsString($token, $adr);
        }
        foreach (['calendar_entry_city', 'calendar_entry_location', 'location_id'] as $token) {
            self::assertStringContainsString($token, $entryMigration);
            self::assertStringContainsString($token, $adr);
        }
        self::assertStringContainsString('filters.cities', $adr);
        self::assertStringContainsString('filters.organizations', $adr);
        self::assertStringContainsString('mehrwertig', $adr);
    }

    /**
     * Prüft die dokumentierte Fusionssemantik auf alle in der ADR genannten Bereiche.
     */
    public function test_documented_merge_semantics_cover_all_affected_tables_and_legacy_rights(): void
    {
        $adr = $this->adr();
        $mergeSection = $this->adrSection($adr, '## Fusionssemantik', '## Abgrenzung zu #336 und #337');

        foreach ([
            'organization_user',
            'organization_relations',
            'district_organization',
            'district_user',
            'district_parish',
            'street_ranges',
            'calendar_entry_city',
            'calendar_entry_organization',
            'city_user',
            'parish_user',
            'legacy_city_id',
            'successor_organization_id',
        ] as $token) {
            self::assertStringContainsString($token, $mergeSection, 'Fusionssemantik fehlt: '.$token);
        }

        self::assertStringContainsString('D - 1 Tag', $mergeSection);
        self::assertStringContainsString('legacy_city_id', $mergeSection);
        self::assertStringContainsString('Bei Bezirksfusion', $mergeSection);
        self::assertStringContainsString('district_organization`-Zuordnungen des alten Bezirks', $mergeSection);
        self::assertStringContainsString('Rangfolge `r < w < a`', $mergeSection);
        self::assertStringContainsString('Higher wins', $mergeSection);
        self::assertStringContainsString('niemals herabgestuft', $mergeSection);
        self::assertStringContainsString('(city_id, user_id)', $mergeSection);
        self::assertStringContainsString('Die Fusion **muss**', $mergeSection);
        self::assertStringContainsString('noch nicht implementiert', $mergeSection);
        self::assertStringNotContainsString('Die Fusion wird transaktional ausgeführt', $mergeSection);
        $this->assertMethodExists(Organization::class, 'districts');
        $this->assertMethodExists(District::class, 'organizations');
        $this->assertMethodExists(District::class, 'users');
        $this->assertMethodExists(OrganizationService::class, 'merge');
        $this->assertMethodExists(OrganizationBackfillService::class, 'backfill');
        $this->assertMethodExists(Organization::class, 'forCity');
        $this->assertMethodExists(District::class, 'scopeActiveAt');
    }

    /**
     * Prüft die korrigierte Beschreibung von Kalenderprojektion, Änderungshistorie und Synchronisation.
     */
    public function test_documented_calendar_change_and_sync_paths_match_code(): void
    {
        $adr = $this->adr();
        $projection = $this->appSource('Calendar/Services/CalendarProjectionService.php');
        $sync = $this->appSource('Calendar/Services/CalendarSyncService.php');

        self::assertStringContainsString('function recordChange(', $projection);
        self::assertStringContainsString('CalendarEntryChange::query()->create(', $projection);
        self::assertStringContainsString("DB::table('calendar_sync_tokens')", $sync);
        self::assertStringContainsString("DB::table('calendar_entry_changes')", $sync);
        self::assertStringContainsString('function prune(', $sync);

        self::assertStringContainsString('CalendarProjectionService::recordChange()', $adr);
        self::assertStringContainsString('`calendar_entry_changes`', $adr);
        self::assertStringContainsString('`CalendarSyncService` schreibt und liest `calendar_sync_tokens`', $adr);
        self::assertStringContainsString('liest `calendar_entry_changes`', $adr);
        self::assertStringContainsString('entfernt in `prune()`', $adr);
    }

    /**
     * Prüft, dass das Technikhandbuch auf ADR 001 verweist und den korrigierten Stand wiedergibt.
     */
    public function test_technical_manual_links_adr_and_reflects_corrected_state(): void
    {
        $architecture = $this->architecture();
        $index = $this->readDocument('index.md');

        self::assertStringContainsString('adr/001-organisationsmodell.md', $index);
        self::assertStringContainsString('ADR 001', $architecture);
        self::assertStringContainsString('adr/001-organisationsmodell.md', $architecture);
        self::assertStringContainsString('building_revisions', $architecture);
        self::assertStringContainsString('organization_integrations', $architecture);
        self::assertStringContainsString('calendar_entry_organization', $architecture);
        self::assertStringContainsString('OrganizationArchitectureContractFeatureTest', $architecture);
        self::assertStringContainsString('OrganizationArchitectureDocumentationTest.php', $architecture);
        self::assertStringContainsString('district_parish', $architecture);
    }

    /**
     * Prüft die Kindumgebung, die MariaDB-Ausnahme und die Abwesenheit global erzwungener DB-Werte.
     */
    public function test_test_command_isolates_sqlite_but_preserves_only_the_guarded_mariadb_environment(): void
    {
        self::assertTrue((new ReflectionClass(TestCommand::class))->hasMethod('clearEnv'));
        self::assertTrue((new ReflectionClass(TestCommand::class))->hasMethod('phpUnitEnvironment'));
        self::assertTrue((new ReflectionClass(TestCommand::class))->hasMethod('usesExplicitMariaDbTestEnvironment'));

        $command = $this->appSource('Console/Commands/TestCommand.php');
        self::assertStringContainsString('$this->clearEnv();', $command);
        self::assertStringContainsString('phpUnitEnvironment()', $command);
        self::assertStringContainsString("'DB_CONNECTION' => 'sqlite'", $command);
        self::assertStringContainsString("'DB_DATABASE' => ':memory:'", $command);
        self::assertStringContainsString("=== 'pfarrplaner_mariadb_test'", $command);
        self::assertStringContainsString("=== 'pfarrplaner_test'", $command);

        $phpunit = file_get_contents(dirname(__DIR__, 2).'/phpunit.xml');
        self::assertIsString($phpunit);
        self::assertStringContainsString('name="APP_ENV" value="testing" force="true"', $phpunit);
        self::assertStringContainsString('name="CACHE_STORE" value="array" force="true"', $phpunit);
        self::assertStringContainsString('name="DB_CONNECTION" value="sqlite"/>', $phpunit);
        self::assertStringContainsString('name="DB_DATABASE" value=":memory:"/>', $phpunit);
        self::assertStringNotContainsString('name="DB_CONNECTION" value="sqlite" force="true"', $phpunit);
        self::assertStringNotContainsString('name="DB_DATABASE" value=":memory:" force="true"', $phpunit);

        $guard = file_get_contents(dirname(__DIR__, 2).'/tests/MariaDb/MariaDbTestEnvironmentTest.php');
        self::assertIsString($guard);
        self::assertStringContainsString("assertSame('mysql', \$connection->getDriverName())", $guard);
        self::assertStringContainsString("assertSame('pfarrplaner_mariadb_test', \$connection->getDatabaseName())", $guard);
    }

    /**
     * Liefert einen Abschnitt aus einem Markdown-Dokument.
     */
    private function adrSection(string $document, string $start, string $end): string
    {
        $startPosition = strpos($document, $start);
        self::assertNotFalse($startPosition, 'Fehlender Abschnitt: '.$start);
        $endPosition = strpos($document, $end, $startPosition);
        self::assertNotFalse($endPosition, 'Fehlender Folgeabschnitt: '.$end);

        return substr($document, $startPosition, $endPosition - $startPosition);
    }

    /**
     * Prüft, dass eine Methode an einer Klasse vorhanden ist.
     *
     * @param  class-string  $class  Zu prüfende Klasse.
     * @param  string  $method  Erwartete Methode.
     */
    private function assertMethodExists(string $class, string $method): void
    {
        self::assertTrue(
            (new ReflectionClass($class))->hasMethod($method),
            $class.'::'.$method.' fehlt.'
        );
    }

    /**
     * Liefert den Quelltext einer Methode.
     */
    private function methodSource(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        self::assertIsString($file);
        $lines = file($file);
        self::assertIsArray($lines);
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();
        self::assertIsInt($startLine);
        self::assertIsInt($endLine);

        return implode('', array_slice(
            $lines,
            $startLine - 1,
            $endLine - $startLine + 1
        ));
    }
}
