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

use App\Models\Leave\Absence;
use App\Models\Leave\Pool;
use App\Models\Leave\Replacement;
use App\Models\Liturgy\Song;
use App\Models\Liturgy\Songbook;
use App\Models\Location;
use App\Models\Parish;
use App\Models\People\User;
use App\Models\Places\City;
use App\Models\Service;
use App\Services\LegacyPivotConstraintService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Prüft Deduplizierung, Orphan-Bereinigung, Constraints und Löschregeln der Legacy-Tabellen.
 */
class LegacySchemaIntegrityFeatureTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Weitere Legacy-Pivots werden deterministisch bereinigt und eindeutig abgesichert.
     */
    public function test_remaining_legacy_pivots_are_deduplicated_and_constrained(): void
    {
        /** @var LegacyIntegrityMigrationLifecycle $migration */
        $migration = require database_path('migrations/2026_12_31_130000_enforce_legacy_schema_integrity.php');
        $migration->down();

        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $otherUser = User::factory()->createOne();
        $parish = Parish::factory()->createOne(['city_id' => $city->id]);
        $pool = Pool::factory()->createOne();
        $absence = Absence::factory()->createOne(['user_id' => $user->id]);
        $replacement = Replacement::factory()->createOne(['absence_id' => $absence->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $service = Service::factory()->createOne(['city_id' => $city->id, 'location_id' => $location->id]);
        $now = now();
        $groupId = DB::table('service_groups')->insertGetId([
            'name' => 'Legacy-Gruppe',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $tagId = DB::table('tags')->insertGetId([
            'code' => 'LEG',
            'name' => 'Legacy-Tag',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $song = Song::factory()->createOne();
        $songbook = Songbook::factory()->createOne();

        $cases = [
            'absence_user' => ['absence_id' => $absence->id, 'user_id' => $user->id],
            'replacement_user' => ['replacement_id' => $replacement->id, 'user_id' => $user->id],
            'service_service_group' => ['service_id' => $service->id, 'service_group_id' => $groupId],
            'service_tag' => ['service_id' => $service->id, 'tag_id' => $tagId],
            'service_user' => ['service_id' => $service->id, 'user_id' => $user->id, 'category' => 'P'],
            'user_approver' => ['user_id' => $user->id, 'approver_id' => $otherUser->id],
            'user_home' => ['user_id' => $user->id, 'city_id' => $city->id],
            'user_scopes' => ['user_id' => $user->id, 'city_id' => $city->id],
            'user_user' => ['user_id' => $user->id, 'related_user_id' => $otherUser->id, 'relation' => 'vacation_admin'],
            'song_songbook' => ['song_id' => $song->id, 'songbook_id' => $songbook->id],
            'subscriptions' => ['user_id' => $user->id, 'city_id' => $city->id, 'subscription_type' => 1],
            'user_settings' => ['user_id' => $user->id, 'key' => 'theme', 'value' => 'dark'],
        ];

        $firstIds = [];
        $uniqueKeys = [];
        foreach ($cases as $table => $attributes) {
            $uniqueKeys[$table] = array_intersect_key(
                $attributes,
                array_flip(LegacyPivotConstraintService::UNIQUE_CONSTRAINTS[$table])
            );
            $row = $this->withTimestamps($table, $attributes);
            if (Schema::hasColumn($table, 'id')) {
                $firstIds[$table] = DB::table($table)->insertGetId($row);
            } else {
                DB::table($table)->insert($row);
                $firstIds[$table] = null;
            }
            $duplicate = $row;
            if (array_key_exists('value', $duplicate)) {
                $duplicate['value'] = 'light';
            }
            DB::table($table)->insert($duplicate);
            self::assertSame(2, $this->countByAttributes($table, $uniqueKeys[$table]));
        }

        $audit = app(LegacyPivotConstraintService::class)->audit();
        foreach (array_keys($cases) as $table) {
            self::assertSame(1, $audit['duplicate_groups'][$table] ?? null, 'Duplikatgruppe fehlt: '.$table);
        }

        $migration->up();

        foreach ($cases as $table => $attributes) {
            $keys = $uniqueKeys[$table];
            self::assertSame(1, $this->countByAttributes($table, $keys), 'Bereinigung fehlgeschlagen: '.$table);
            if ($firstIds[$table] !== null) {
                self::assertSame(
                    $firstIds[$table],
                    DB::table($table)->where($keys)->value('id'),
                    'Kleinste ID wurde nicht behalten: '.$table
                );
            }
        }
        self::assertSame('dark', DB::table('user_settings')->where('user_id', $user->id)->value('value'));

        $auditAfter = app(LegacyPivotConstraintService::class)->audit();
        foreach ($auditAfter['duplicate_groups'] as $table => $groups) {
            self::assertSame(0, $groups, 'Verbleibende Duplikatgruppe: '.$table);
        }
        foreach ($auditAfter['orphan_rows'] as $column => $count) {
            self::assertSame(0, $count, 'Verbleibende verwaiste FK-Zeile: '.$column);
        }

        $this->expectException(QueryException::class);
        DB::table('absence_user')->insert($this->withTimestamps('absence_user', $cases['absence_user']));
    }

    /**
     * Verwaiste Legacy-Zeilen werden protokolliert und vor neuen Fremdschlüsseln entfernt.
     */
    public function test_orphaned_legacy_rows_are_removed_before_foreign_keys_are_added(): void
    {
        /** @var LegacyIntegrityMigrationLifecycle $migration */
        $migration = require database_path('migrations/2026_12_31_130000_enforce_legacy_schema_integrity.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('legacy_integrity_constraints'));
        foreach (LegacyPivotConstraintService::UNIQUE_CONSTRAINTS as $table => $columns) {
            self::assertFalse(
                $this->hasUniqueIndex($table, $columns),
                'Rollback hinterließ einen neuen Unique-Index: '.$table
            );
        }
        self::assertFalse($this->hasForeignKey('song_songbook', 'song_id', 'songs'));
        self::assertFalse($this->hasForeignKey('user_user', 'related_user_id', 'users'));
        self::assertFalse($this->hasForeignKey('liturgy_items', 'liturgy_block_id', 'liturgy_blocks'));
        // Nur für die Simulation historischer Waisen werden auf MariaDB noch
        // vorhandene Alt-Fremdschlüssel entfernt. Die Rollback-Wirkung selbst
        // wird im folgenden Test separat geprüft.
        foreach (LegacyPivotConstraintService::FOREIGN_KEYS as $table => $definitions) {
            foreach (array_keys($definitions) as $column) {
                $this->dropForeignKeyOnColumn($table, $column);
            }
        }

        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $otherUser = User::factory()->createOne();
        $abandonedUser = User::factory()->createOne();
        $absence = Absence::factory()->createOne(['user_id' => $user->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $service = Service::factory()->createOne(['city_id' => $city->id, 'location_id' => $location->id]);
        $song = Song::factory()->createOne();
        $songbook = Songbook::factory()->createOne();
        $now = now();
        $connectionId = DB::table('calendar_connections')->insertGetId([
            'user_id' => $user->id,
            'title' => 'Altverbindung',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $validAbsenceUserId = DB::table('absence_user')->insertGetId($this->withTimestamps('absence_user', [
            'absence_id' => $absence->id,
            'user_id' => $user->id,
        ]));
        $orphanAbsenceUserId = DB::table('absence_user')->insertGetId($this->withTimestamps('absence_user', [
            'absence_id' => 999999,
            'user_id' => $user->id,
        ]));
        $orphanApprovalId = DB::table('approvals')->insertGetId($this->withTimestamps('approvals', [
            'absence_id' => 999999,
            'user_id' => $user->id,
            'status' => 'alt',
        ]));
        $orphanCommentId = DB::table('comments')->insertGetId($this->withTimestamps('comments', [
            'user_id' => 999999,
            'body' => 'verwaist',
            'private' => 0,
            'commentable_id' => $service->id,
            'commentable_type' => 'service',
        ]));
        $orphanSongSongbookId = DB::table('song_songbook')->insertGetId($this->withTimestamps('song_songbook', [
            'song_id' => 999999,
            'songbook_id' => $songbook->id,
        ]));
        $validUserUserId = DB::table('user_user')->insertGetId([
            'user_id' => $user->id,
            'related_user_id' => $otherUser->id,
            'relation' => 'vacation_admin',
        ]);
        $orphanUserUserId = DB::table('user_user')->insertGetId([
            'user_id' => $user->id,
            'related_user_id' => 999999,
            'relation' => 'vacation_admin',
        ]);
        $orphanConnectionEntryId = DB::table('calendar_connection_entries')->insertGetId(
            $this->withTimestamps('calendar_connection_entries', [
                'calendar_connection_id' => $connectionId,
                'service_id' => 999999,
                'foreign_id' => 'alt',
            ])
        );
        $orphanChannelId = DB::table('ad_channels')->insertGetId($this->withTimestamps('ad_channels', [
            'name' => 'Altkanal',
            'slug' => 'altkanal',
            'city_id' => 999999,
        ]));
        $orphanBlockId = DB::table('liturgy_blocks')->insertGetId($this->withTimestamps('liturgy_blocks', [
            'service_id' => 999999,
            'title' => 'Altblock',
        ]));
        $orphanItemId = DB::table('liturgy_items')->insertGetId($this->withTimestamps('liturgy_items', [
            'liturgy_block_id' => 999999,
            'title' => 'Altelement',
            'data_type' => 'freetext',
        ]));

        $audit = app(LegacyPivotConstraintService::class)->audit();
        foreach ([
            'absence_user.absence_id',
            'approvals.absence_id',
            'comments.user_id',
            'song_songbook.song_id',
            'user_user.related_user_id',
            'calendar_connection_entries.service_id',
            'ad_channels.city_id',
            'liturgy_blocks.service_id',
            'liturgy_items.liturgy_block_id',
        ] as $key) {
            self::assertSame(1, $audit['orphan_rows'][$key] ?? null, 'Orphan-Zählung fehlt: '.$key);
        }

        $migration->up();

        self::assertSame(1, DB::table('absence_user')->where('id', $validAbsenceUserId)->count());
        self::assertSame(0, DB::table('absence_user')->where('id', $orphanAbsenceUserId)->count());
        self::assertSame(0, DB::table('approvals')->where('id', $orphanApprovalId)->count());
        self::assertSame(0, DB::table('comments')->where('id', $orphanCommentId)->count());
        self::assertSame(0, DB::table('song_songbook')->where('id', $orphanSongSongbookId)->count());
        self::assertSame(1, DB::table('user_user')->where('id', $validUserUserId)->count());
        self::assertSame(0, DB::table('user_user')->where('id', $orphanUserUserId)->count());
        self::assertSame(0, DB::table('calendar_connection_entries')->where('id', $orphanConnectionEntryId)->count());
        self::assertSame(0, DB::table('ad_channels')->where('id', $orphanChannelId)->count());
        self::assertSame(0, DB::table('liturgy_blocks')->where('id', $orphanBlockId)->count());
        self::assertSame(0, DB::table('liturgy_items')->where('id', $orphanItemId)->count());

        $auditAfter = app(LegacyPivotConstraintService::class)->audit();
        foreach ($auditAfter['orphan_rows'] as $column => $count) {
            self::assertSame(0, $count, 'Verbleibende verwaiste FK-Zeile: '.$column);
        }
        self::assertSame(1, DB::table('absence_user')->where('user_id', $user->id)->count());
        self::assertSame(1, DB::table('users')->where('id', $abandonedUser->id)->count());
    }

    /**
     * Kaskadierende Fremdschlüssel entfernen abhängige Zuordnungen beim Löschen der Eltern.
     */
    public function test_legacy_relations_cascade_on_parent_deletion(): void
    {
        $city = City::factory()->createOne();
        $user = User::factory()->createOne();
        $otherUser = User::factory()->createOne();
        $parish = Parish::factory()->createOne(['city_id' => $city->id]);
        $pool = Pool::factory()->createOne();
        $absence = Absence::factory()->createOne(['user_id' => $user->id]);
        $replacement = Replacement::factory()->createOne(['absence_id' => $absence->id]);
        $location = Location::factory()->createOne(['city_id' => $city->id]);
        $service = Service::factory()->createOne(['city_id' => $city->id, 'location_id' => $location->id]);
        $now = now();

        $this->insertPivot('city_user', ['city_id' => $city->id, 'user_id' => $user->id, 'permission' => 'w', 'sorting' => 0, ...$this->timestampPair($now)]);
        $this->insertPivot('parish_user', ['parish_id' => $parish->id, 'user_id' => $user->id, ...$this->timestampPair($now)]);
        $this->insertPivot('pool_user', ['pool_id' => $pool->id, 'user_id' => $otherUser->id, ...$this->timestampPair($now)]);
        $this->insertPivot('absence_user', ['absence_id' => $absence->id, 'user_id' => $user->id, ...$this->timestampPair($now)]);
        $this->insertPivot('replacement_user', ['replacement_id' => $replacement->id, 'user_id' => $user->id, ...$this->timestampPair($now)]);
        $this->insertPivot('service_user', ['service_id' => $service->id, 'user_id' => $user->id, 'category' => 'P', ...$this->timestampPair($now)]);
        $this->insertPivot('user_home', ['user_id' => $user->id, 'city_id' => $city->id, ...$this->timestampPair($now)]);
        $this->insertPivot('user_scopes', ['user_id' => $user->id, 'city_id' => $city->id]);
        $this->insertPivot('user_user', ['user_id' => $user->id, 'related_user_id' => $otherUser->id, 'relation' => 'vacation_admin']);
        $this->insertPivot('comments', [
            'user_id' => $user->id,
            'body' => 'Kommentar',
            'private' => 0,
            'commentable_id' => $service->id,
            'commentable_type' => 'service',
            ...$this->timestampPair($now),
        ]);
        $this->insertPivot('subscriptions', [
            'user_id' => $user->id,
            'city_id' => $city->id,
            'subscription_type' => 1,
            ...$this->timestampPair($now),
        ]);
        $this->insertPivot('user_settings', [
            'user_id' => $user->id,
            'key' => 'theme',
            'value' => 'dark',
            ...$this->timestampPair($now),
        ]);
        $groupId = DB::table('service_groups')->insertGetId(['name' => 'Gruppe', ...$this->timestampPair($now)]);
        $tagId = DB::table('tags')->insertGetId(['code' => 'TAG', 'name' => 'Tag', ...$this->timestampPair($now)]);
        $song = Song::factory()->createOne();
        $songbook = Songbook::factory()->createOne();
        $this->insertPivot('service_service_group', ['service_id' => $service->id, 'service_group_id' => $groupId, ...$this->timestampPair($now)]);
        $this->insertPivot('service_tag', ['service_id' => $service->id, 'tag_id' => $tagId, ...$this->timestampPair($now)]);
        $this->insertPivot('song_songbook', ['song_id' => $song->id, 'songbook_id' => $songbook->id, ...$this->timestampPair($now)]);
        $channelId = DB::table('ad_channels')->insertGetId([
            'name' => 'Kanal',
            'slug' => 'kanal',
            'city_id' => $city->id,
            ...$this->timestampPair($now),
        ]);

        DB::table('users')->where('id', $user->id)->delete();

        foreach ([
            ['city_user', ['user_id' => $user->id]],
            ['parish_user', ['user_id' => $user->id]],
            ['absence_user', ['user_id' => $user->id]],
            ['replacement_user', ['user_id' => $user->id]],
            ['service_user', ['user_id' => $user->id]],
            ['user_home', ['user_id' => $user->id]],
            ['user_scopes', ['user_id' => $user->id]],
            ['user_user', ['user_id' => $user->id]],
            ['comments', ['user_id' => $user->id]],
            ['subscriptions', ['user_id' => $user->id]],
            ['user_settings', ['user_id' => $user->id]],
        ] as [$table, $where]) {
            self::assertSame(0, DB::table($table)->where($where)->count(), 'Kaskade fehlt für '.$table);
        }

        DB::table('services')->where('id', $service->id)->delete();
        foreach (['service_service_group' => ['service_id' => $service->id], 'service_tag' => ['service_id' => $service->id]] as $table => $where) {
            self::assertSame(0, DB::table($table)->where($where)->count(), 'Kaskade fehlt für '.$table);
        }

        DB::table('songbooks')->where('id', $songbook->id)->delete();
        self::assertSame(0, DB::table('song_songbook')->where('songbook_id', $songbook->id)->count());

        DB::table('pools')->where('id', $pool->id)->delete();
        self::assertSame(0, DB::table('pool_user')->where('pool_id', $pool->id)->count());

        DB::table('cities')->where('id', $city->id)->delete();
        self::assertSame(0, DB::table('ad_channels')->where('id', $channelId)->count());
    }

    /**
     * Prüft einen Unique-Index mit exakt diesen Spalten.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Erwartete Spalten.
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) === true && ($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft einen Index mit exakt diesem Namen.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $indexName  Indexname.
     */
    private function hasIndexName(string $table, string $indexName): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft einen kaskadierenden Fremdschlüssel auf die Zielspalte `id`.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $column  Fremdschlüsselspalte.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     */
    private function hasForeignKey(string $table, string $column, string $foreignTable): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $onDelete = $foreignKey['on_delete'] ?? null;
            if (($foreignKey['columns'] ?? []) === [$column]
                && ($foreignKey['foreign_table'] ?? null) === $foreignTable
                && is_string($onDelete)
                && strtolower($onDelete) === 'cascade') {
                return true;
            }
        }

        return false;
    }

    /**
     * Entfernt vorhandene Fremdschlüssel einer Spalte für die Orphan-Simulation.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $column  Fremdschlüsselspalte.
     */
    private function dropForeignKeyOnColumn(string $table, string $column): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            if (! is_array($columns) || ! in_array($column, $columns, true)) {
                continue;
            }
            $name = $foreignKey['name'] ?? null;
            if (is_string($name) && $name !== '') {
                Schema::table($table, static function (Blueprint $blueprint) use ($name): void {
                    $blueprint->dropForeign($name);
                });
            } else {
                Schema::table($table, static function (Blueprint $blueprint) use ($column): void {
                    $blueprint->dropForeign([$column]);
                });
            }
        }
    }

    /**
     * Der Rollback entfernt nur die von der Migration ergänzten Constraints.
     */
    public function test_rollback_preserves_preexisting_unique_and_foreign_keys(): void
    {
        /** @var LegacyIntegrityMigrationLifecycle $migration */
        $migration = require database_path('migrations/2026_12_31_130000_enforce_legacy_schema_integrity.php');
        $migration->down();
        self::assertFalse(Schema::hasTable('legacy_integrity_constraints'));

        Schema::table('absence_user', static function (Blueprint $table): void {
            $table->unique(['absence_id', 'user_id'], 'preexisting_absence_user_pair_unique');
        });
        $createdCommentForeignKey = false;
        if (! $this->hasForeignKey('comments', 'user_id', 'users')) {
            Schema::table('comments', static function (Blueprint $table): void {
                $table->foreign('user_id', 'preexisting_comments_user_foreign')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();
            });
            $createdCommentForeignKey = true;
        }

        $migration->up();

        self::assertTrue($this->hasIndexName('absence_user', 'preexisting_absence_user_pair_unique'));
        self::assertTrue($this->hasForeignKey('comments', 'user_id', 'users'));
        self::assertTrue($this->hasUniqueIndex('service_tag', ['service_id', 'tag_id']));
        self::assertTrue($this->hasForeignKey('song_songbook', 'song_id', 'songs'));
        self::assertGreaterThan(0, DB::table('legacy_integrity_constraints')->count());

        $migration->down();

        self::assertTrue($this->hasIndexName('absence_user', 'preexisting_absence_user_pair_unique'));
        self::assertTrue($this->hasForeignKey('comments', 'user_id', 'users'));
        self::assertFalse($this->hasUniqueIndex('service_tag', ['service_id', 'tag_id']));
        self::assertFalse($this->hasForeignKey('song_songbook', 'song_id', 'songs'));
        self::assertFalse(Schema::hasTable('legacy_integrity_constraints'));

        Schema::table('absence_user', static function (Blueprint $table): void {
            $table->dropUnique('preexisting_absence_user_pair_unique');
        });
        if ($createdCommentForeignKey) {
            Schema::table('comments', static function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
            });
        }
        $migration->up();
    }

    /**
     * Ergänzt Zeitstempel, falls die Legacy-Tabelle diese Spalten besitzt.
     *
     * @param  string  $table  Tabellenname.
     * @param  array<string, mixed>  $attributes  Einzufügende Attribute.
     * @return array<string, mixed> Attribute mit Zeitstempeln.
     */
    private function withTimestamps(string $table, array $attributes): array
    {
        $now = now();
        if (Schema::hasColumn($table, 'created_at')) {
            $attributes['created_at'] = $now;
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $attributes['updated_at'] = $now;
        }

        return $attributes;
    }

    /**
     * Liefert ein Zeitstempel-Paar für direkte Pivot-Inserts.
     *
     * @param  \DateTimeInterface  $now  Aktueller Zeitpunkt.
     * @return array{created_at: \DateTimeInterface, updated_at: \DateTimeInterface} Zeitstempel.
     */
    private function timestampPair(\DateTimeInterface $now): array
    {
        return ['created_at' => $now, 'updated_at' => $now];
    }

    /**
     * Fügt eine Zeile direkt in eine Tabelle ein.
     *
     * @param  string  $table  Tabellenname.
     * @param  array<string, mixed>  $attributes  Einzufügende Attribute.
     */
    private function insertPivot(string $table, array $attributes): void
    {
        DB::table($table)->insert($attributes);
    }

    /**
     * Zählt Zeilen anhand der Schlüsselattribute.
     *
     * @param  string  $table  Tabellenname.
     * @param  array<string, mixed>  $attributes  Filterattribute.
     */
    private function countByAttributes(string $table, array $attributes): int
    {
        return DB::table($table)->where($attributes)->count();
    }
}

/**
 * Minimaler Vertrag der geladenen Legacy-Integritätsmigration.
 */
interface LegacyIntegrityMigrationLifecycle
{
    public function up(): void;

    public function down(): void;
}
