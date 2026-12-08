<?php

namespace Tests\Feature;

use App\HomeScreen\Tabs\AdminBackupHomeScreenTab;
use App\Models\People\User;
use App\Services\RoleService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Prüft die Backup-Übersicht des Admin-Reiters auf Basis der exportierten
 * Statusdatei der Backup-CLI.
 */
class AdminBackupHomeScreenTabFeatureTest extends TestCase
{
    /**
     * Zeigt den CLI-Hinweis, solange keine Statusdatei vorliegt.
     */
    public function test_tab_without_status_file_shows_empty_overview(): void
    {
        Storage::fake('backups');

        $tab = new AdminBackupHomeScreenTab([]);
        $data = $tab->toArray();

        $this->assertIsArray($data);
        $this->assertSame([], $data['backups']);
        $this->assertSame(['hasStatus' => false, 'generatedAt' => null], $data['backupOverview']);
    }

    /**
     * Zeigt Ziele und Snapshot-Informationen in der Anzeigezeitzone.
     */
    public function test_tab_maps_backup_status_file_to_table_rows(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('status.json', json_encode([
            'version' => 1,
            'generated_at' => '2026-01-02T11:34:00Z',
            'targets' => [
                [
                    'name' => 'offsite',
                    'type' => 'sftp',
                    'enabled' => true,
                    'required' => true,
                    'destination' => 'sftp:***@backup.example.net:/backups',
                    'reachable' => true,
                    'healthy' => true,
                    'snapshots' => [
                        [
                            'snapshot_id' => 'older',
                            'time' => '2025-12-31T22:10:00Z',
                            'backup_id' => '20251231T221000Z',
                        ],
                        [
                            'snapshot_id' => 'newest',
                            'time' => '2026-01-01T10:00:00Z',
                            'backup_id' => '20260101T100000Z',
                        ],
                    ],
                ],
                [
                    'name' => 'local',
                    'type' => 'local',
                    'enabled' => true,
                    'required' => true,
                    'destination' => './backups/restic',
                    'reachable' => false,
                    'healthy' => false,
                    'snapshots' => [],
                ],
            ],
        ], JSON_THROW_ON_ERROR));

        $data = (new AdminBackupHomeScreenTab([]))->toArray();

        $this->assertIsArray($data);
        $this->assertSame(
            ['hasStatus' => true, 'generatedAt' => '02.01.2026 12:34'],
            $data['backupOverview'],
        );
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $data['backups'];
        $this->assertCount(2, $rows);
        $this->assertSame('offsite', $rows[0]['name']);
        $this->assertSame('sftp:***@backup.example.net:/backups', $rows[0]['destination']);
        $this->assertTrue($rows[0]['reachable']);
        $this->assertTrue($rows[0]['healthy']);
        $this->assertSame(2, $rows[0]['amount']);
        $this->assertSame('01.01.2026 11:00', $rows[0]['newest']);
        $this->assertSame('20260101T100000Z', $rows[0]['newestBackupId']);
        $this->assertSame(0, $rows[1]['amount']);
        $this->assertNull($rows[1]['newest']);
        $this->assertFalse($rows[1]['reachable']);
    }

    /**
     * Behandelt eine beschädigte Statusdatei wie eine fehlende Übersicht.
     */
    public function test_tab_ignores_invalid_status_file(): void
    {
        Storage::fake('backups');
        Storage::disk('backups')->put('status.json', '{kein gültiges JSON');

        $data = (new AdminBackupHomeScreenTab([]))->toArray();

        $this->assertIsArray($data);
        $this->assertSame([], $data['backups']);
        $this->assertSame(['hasStatus' => false, 'generatedAt' => null], $data['backupOverview']);
    }

    /**
     * Prüft, dass nur Administrator:innen den Reiter sehen.
     */
    public function test_tab_is_only_available_to_administrators(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(RoleService::ROLE_SUPER_ADMIN);

        $tab = new AdminBackupHomeScreenTab([]);

        $this->assertTrue($tab->isAvailable($admin));
        $this->assertFalse($tab->isAvailable(User::factory()->create()));
    }
}
