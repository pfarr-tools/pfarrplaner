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

namespace App\Services;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bereinigt doppelte Legacy-Pivotzeilen und ergänzt eindeutige Constraints.
 *
 * Die erste Ausbaustufe (`apply`) sichert die zentralen Zuordnungspivots.
 * `applyRemaining` schließt die verbleibenden Legacy-Pivots, Relationstabellen
 * und fehlenden kaskadierenden Fremdschlüssel deterministisch ab. Beide
 * Schritte sind idempotent und können auf SQLite sowie MariaDB laufen.
 */
class LegacyPivotConstraintService
{
    /** @var array<string, list<string>> Pivot-Tabellen der ersten Ausbaustufe. */
    private const PIVOTS = [
        'city_user' => ['city_id', 'user_id'],
        'parish_user' => ['parish_id', 'user_id'],
        'pool_user' => ['pool_id', 'user_id'],
        'city_pool' => ['city_id', 'pool_id'],
        'calendar_connection_city' => ['calendar_connection_id', 'city_id'],
    ];

    /**
     * Weitere Legacy-Pivots und Relationstabellen mit fachlicher Eindeutigkeit.
     *
     * @var array<string, list<string>>
     */
    public const UNIQUE_CONSTRAINTS = [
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

    /**
     * Fehlende kaskadierende Fremdschlüssel der Legacy-Tabellen.
     *
     * @var array<string, array<string, string>>
     */
    public const FOREIGN_KEYS = [
        'absence_user' => [
            'absence_id' => 'absences',
            'user_id' => 'users',
        ],
        'approvals' => [
            'absence_id' => 'absences',
            'user_id' => 'users',
        ],
        'comments' => [
            'user_id' => 'users',
        ],
        'song_songbook' => [
            'song_id' => 'songs',
            'songbook_id' => 'songbooks',
        ],
        'user_user' => [
            'user_id' => 'users',
            'related_user_id' => 'users',
        ],
        'calendar_connection_entries' => [
            'service_id' => 'services',
        ],
        'ad_channels' => [
            'city_id' => 'cities',
        ],
        'liturgy_blocks' => [
            'service_id' => 'services',
        ],
        'liturgy_items' => [
            'liturgy_block_id' => 'liturgy_blocks',
        ],
    ];

    /**
     * Interne Hilfstabelle zur Nachverfolgung der von dieser Migration ergänzten Constraints.
     */
    private const MARKER_TABLE = 'legacy_integrity_constraints';

    /**
     * Entfernt Duplikate (kleinste ID bleibt) und legt Unique-Indizes an.
     *
     * @return array<string, int> Anzahl entfernter Duplikate je Tabelle.
     */
    public function apply(): array
    {
        $removed = [];
        foreach (self::PIVOTS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $removed[$table] = 0;

                continue;
            }
            $removed[$table] = $this->deduplicate($table, $columns);
            if (! $this->hasUniqueIndex($table, $columns)) {
                Schema::table($table, static function (Blueprint $blueprint) use ($columns): void {
                    $blueprint->unique($columns);
                });
            }
        }

        return $removed;
    }

    /**
     * Misst doppelte Pivotzeilen und verwaiste Fremdschlüssel vor der Bereinigung.
     *
     * @return array{duplicate_groups: array<string, int>, orphan_rows: array<string, int>}
     */
    public function audit(): array
    {
        $duplicateGroups = [];
        $allUnique = self::PIVOTS + self::UNIQUE_CONSTRAINTS;
        foreach ($allUnique as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $duplicateGroups[$table] = count(DB::table($table)
                ->select($columns)
                ->groupBy($columns)
                ->havingRaw('COUNT(*) > 1')
                ->get()
                ->all());
        }

        $orphanRows = [];
        foreach (self::FOREIGN_KEYS as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($definitions as $column => $foreignTable) {
                if (! Schema::hasColumn($table, $column) || ! Schema::hasTable($foreignTable)) {
                    continue;
                }
                $orphanRows[$table.'.'.$column] = DB::table($table.' as child')
                    ->leftJoin($foreignTable.' as parent', 'parent.id', '=', 'child.'.$column)
                    ->whereNotNull('child.'.$column)
                    ->whereNull('parent.id')
                    ->count();
            }
        }

        return [
            'duplicate_groups' => $duplicateGroups,
            'orphan_rows' => $orphanRows,
        ];
    }

    /**
     * Sichert weitere Legacy-Pivots und ergänzt fehlende Fremdschlüssel.
     *
     * Doppelte Zeilen werden deterministisch auf die kleinste vorhandene ID
     * reduziert. Verwaiste Fremdschlüsselzeilen werden vor dem Anlegen eines
     * Constraints entfernt. Die Rückgabe dokumentiert die vorgenommenen
     * Bereinigungen für Protokollierung und Tests.
     *
     * @return array{
     *     deduplicated: array<string, int>,
     *     orphans_removed: array<string, int>,
     *     foreign_keys_added: list<string>
     * }
     */
    public function applyRemaining(): array
    {
        $this->ensureMarkerTable();
        $deduplicated = [];
        foreach (self::UNIQUE_CONSTRAINTS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $deduplicated[$table] = 0;

                continue;
            }
            $deduplicated[$table] = $this->deduplicate($table, $columns);
            if (! $this->hasUniqueIndex($table, $columns)) {
                $indexName = $this->uniqueConstraintName($table, $columns);
                Schema::table($table, static function (Blueprint $blueprint) use ($columns, $indexName): void {
                    $blueprint->unique($columns, $indexName);
                });
                $this->recordMarker($table, 'unique', $indexName, null, $columns);
            }
        }

        $orphansRemoved = [];
        $foreignKeysAdded = [];
        foreach (self::FOREIGN_KEYS as $table => $definitions) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            foreach ($definitions as $column => $foreignTable) {
                if (! Schema::hasColumn($table, $column) || ! Schema::hasTable($foreignTable)) {
                    continue;
                }
                $key = $table.'.'.$column;
                $orphansRemoved[$key] = $this->removeOrphans($table, $column, $foreignTable);
                if (! $this->hasForeignKey($table, $column, $foreignTable)) {
                    $constraintName = $this->foreignConstraintName($table, $column);
                    Schema::table($table, static function (Blueprint $blueprint) use ($column, $foreignTable, $constraintName): void {
                        $blueprint->foreign($column, $constraintName)
                            ->references('id')
                            ->on($foreignTable)
                            ->cascadeOnDelete();
                    });
                    $this->recordMarker($table, 'foreign', $constraintName, $column, null);
                    $foreignKeysAdded[] = $key;
                }
            }
        }

        return [
            'deduplicated' => $deduplicated,
            'orphans_removed' => $orphansRemoved,
            'foreign_keys_added' => $foreignKeysAdded,
        ];
    }

    /**
     * Nimmt die von `applyRemaining` ergänzten Indizes und Fremdschlüssel zurück.
     *
     * Auf SQLite werden die Fremdschlüssel über einen Tabellen-Rebuild entfernt;
     * auf MariaDB werden ausschließlich die von dieser Migration benannten
     * Constraints gelöscht, damit bestehende Alt-Constraints erhalten bleiben.
     */
    public function rollbackRemaining(): void
    {
        if (! Schema::hasTable(self::MARKER_TABLE)) {
            return;
        }
        /** @var list<object{table_name: string, constraint_type: string, constraint_name: string, column_name: string|null, columns_json: string|null}> $markers */
        $markers = DB::table(self::MARKER_TABLE)
            ->orderBy('id')
            ->get(['table_name', 'constraint_type', 'constraint_name', 'column_name', 'columns_json'])
            ->all();

        foreach ($markers as $marker) {
            if ($marker->constraint_type !== 'foreign') {
                continue;
            }
            $table = $marker->table_name;
            $column = $marker->column_name;
            if ($column === null || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            if (DB::getDriverName() === 'sqlite') {
                if ($this->hasForeignKeyOnColumn($table, $column)) {
                    Schema::table($table, static function (Blueprint $blueprint) use ($column): void {
                        $blueprint->dropForeign([$column]);
                    });
                }

                continue;
            }
            if ($this->hasForeignConstraintName($table, $marker->constraint_name)) {
                $constraintName = $marker->constraint_name;
                Schema::table($table, static function (Blueprint $blueprint) use ($constraintName): void {
                    $blueprint->dropForeign($constraintName);
                });
            }
        }

        foreach ($markers as $marker) {
            if ($marker->constraint_type !== 'unique') {
                continue;
            }
            $table = $marker->table_name;
            if (! Schema::hasTable($table) || ! $this->hasIndexName($table, $marker->constraint_name)) {
                continue;
            }
            $uniqueColumns = [];
            if (is_string($marker->columns_json)) {
                $decoded = json_decode($marker->columns_json, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $column) {
                        if (is_string($column)) {
                            $uniqueColumns[] = $column;
                        }
                    }
                }
            }
            if ($uniqueColumns !== []) {
                $this->ensureForeignKeySupportingIndexes($table, $uniqueColumns);
            }
            $indexName = $marker->constraint_name;
            Schema::table($table, static function (Blueprint $blueprint) use ($indexName): void {
                $blueprint->dropUnique($indexName);
            });
        }

        Schema::dropIfExists(self::MARKER_TABLE);
    }

    /**
     * Legt die interne Markierungstabelle für ergänzte Constraints an.
     */
    private function ensureMarkerTable(): void
    {
        if (Schema::hasTable(self::MARKER_TABLE)) {
            return;
        }
        Schema::create(self::MARKER_TABLE, static function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('table_name', 64);
            $blueprint->string('constraint_type', 16);
            $blueprint->string('constraint_name', 64);
            $blueprint->string('column_name', 64)->nullable();
            $blueprint->text('columns_json')->nullable();
            $blueprint->unique(
                ['table_name', 'constraint_type', 'constraint_name'],
                'legacy_integrity_constraint_marker_unique'
            );
        });
    }

    /**
     * Vermerkt einen von dieser Migration ergänzten Constraint.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $type  `unique` oder `foreign`.
     * @param  string  $name  Constraint- bzw. Indexname.
     * @param  string|null  $column  Fremdschlüsselspalte bei `foreign`.
     * @param  list<string>|null  $columns  Spalten bei `unique`.
     */
    private function recordMarker(string $table, string $type, string $name, ?string $column, ?array $columns): void
    {
        DB::table(self::MARKER_TABLE)->updateOrInsert(
            [
                'table_name' => $table,
                'constraint_type' => $type,
                'constraint_name' => $name,
            ],
            [
                'column_name' => $column,
                'columns_json' => $columns !== null ? (string) json_encode($columns) : null,
            ]
        );
    }

    /**
     * Liefert den eindeutigen Indexnamen der Integritätsmigration.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Schlüsselspalten.
     */
    private function uniqueConstraintName(string $table, array $columns): string
    {
        return 'li_'.$table.'_'.implode('_', $columns).'_unique';
    }

    /**
     * Liefert den Fremdschlüsselnamen der Integritätsmigration.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $column  Fremdschlüsselspalte.
     */
    private function foreignConstraintName(string $table, string $column): string
    {
        return 'legacy_integrity_'.$table.'_'.$column.'_foreign';
    }

    /**
     * Stellt vor dem Entfernen eines Unique-Index die Indexunterstützung für Fremdschlüssel sicher.
     *
     * Auf MariaDB kann ein bestehender Fremdschlüssel den zusammengesetzten
     * Unique-Index als unterstützenden Index verwenden. Vor dessen Rücknahme
     * wird für jede betroffene Fremdschlüsselspalte ein eigener Index angelegt,
     * sofern noch keiner existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $droppedColumns  Spalten des zu entfernenden Unique-Index.
     */
    private function ensureForeignKeySupportingIndexes(string $table, array $droppedColumns): void
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            if (! is_array($columns) || count($columns) !== 1) {
                continue;
            }
            $column = $columns[0];
            $supported = false;
            foreach (Schema::getIndexes($table) as $index) {
                $indexColumns = $index['columns'] ?? [];
                if (! is_array($indexColumns) || $indexColumns === []) {
                    continue;
                }
                if ($indexColumns === $droppedColumns) {
                    continue;
                }
                if ($indexColumns[0] === $column) {
                    $supported = true;

                    break;
                }
            }
            if ($supported) {
                continue;
            }
            $indexName = 'legacy_integrity_fk_'.$table.'_'.$column.'_index';
            Schema::table($table, static function (Blueprint $blueprint) use ($column, $indexName): void {
                $blueprint->index($column, $indexName);
            });
        }
    }

    /**
     * Bereinigt doppelte Zeilen einer Tabelle und behält die kleinste ID.
     *
     * Tabellen ohne ID-Spalte (zum Beispiel `user_scopes`) werden nach dem
     * Entfernen aller Duplikate mit genau einer identischen Zeile aufgefüllt.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Schlüsselspalten.
     * @return int Anzahl entfernter Zeilen.
     */
    private function deduplicate(string $table, array $columns): int
    {
        $hasId = Schema::hasColumn($table, 'id');
        $removed = 0;
        $groups = DB::table($table)
            ->select($columns)
            ->groupBy($columns)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $conditions = [];
            foreach ($columns as $column) {
                $conditions[$column] = $group->{$column} ?? null;
            }

            if ($hasId) {
                $rows = DB::table($table);
                $this->applyConditions($rows, $conditions);
                $ids = $rows->orderBy('id')->pluck('id')->all();
                $keep = $ids[0] ?? null;
                foreach ($ids as $id) {
                    if (! is_scalar($id) || $id === $keep) {
                        continue;
                    }
                    $removed += DB::table($table)->where('id', $id)->delete();
                }

                continue;
            }

            $duplicates = DB::table($table);
            $this->applyConditions($duplicates, $conditions);
            $count = $duplicates->count();
            if ($count > 1) {
                $delete = DB::table($table);
                $this->applyConditions($delete, $conditions);
                $removed += $delete->delete();
                DB::table($table)->insert($conditions);
                $removed -= 1;
            }
        }

        return $removed;
    }

    /**
     * Wendet Spaltenbedingungen inklusive NULL-Werten auf eine Abfrage an.
     *
     * @param  QueryBuilder  $query  Zu filternde Abfrage.
     * @param  array<string, mixed>  $conditions  Spalten und erwartete Werte.
     */
    private function applyConditions(QueryBuilder $query, array $conditions): void
    {
        foreach ($conditions as $column => $value) {
            if ($value === null) {
                $query->whereNull($column);
            } else {
                $query->where($column, $value);
            }
        }
    }

    /**
     * Entfernt Zeilen, deren Fremdschlüssel auf keinen Elterndatensatz zeigen.
     *
     * @param  string  $table  Tabelle mit dem Fremdschlüssel.
     * @param  string  $column  Fremdschlüsselspalte.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     * @return int Anzahl entfernter verwaister Zeilen.
     */
    private function removeOrphans(string $table, string $column, string $foreignTable): int
    {
        $ids = DB::table($table.' as child')
            ->leftJoin($foreignTable.' as parent', 'parent.id', '=', 'child.'.$column)
            ->whereNotNull('child.'.$column)
            ->whereNull('parent.id')
            ->pluck('child.id')
            ->all();
        $removed = 0;
        foreach (array_chunk($ids, 500) as $chunk) {
            $removed += DB::table($table)->whereIn('id', $chunk)->delete();
        }

        return $removed;
    }

    /**
     * Prüft, ob ein Index mit exakt diesem Namen existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $name  Indexname.
     */
    private function hasIndexName(string $table, string $name): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft, ob eine Spalte Teil eines Fremdschlüssels ist.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $column  Spaltenname.
     */
    private function hasForeignKeyOnColumn(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (($foreignKey['columns'] ?? []) === [$column]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft, ob ein passender Unique-Index existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Schlüsselspalten.
     * @return bool True, wenn ein exakt passender Unique-Index vorhanden ist.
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
     * Prüft, ob ein kaskadierender Fremdschlüssel auf die Zielspalte existiert.
     *
     * @param  string  $table  Tabelle mit dem Fremdschlüssel.
     * @param  string  $column  Fremdschlüsselspalte.
     * @param  string  $foreignTable  Referenzierte Tabelle.
     * @return bool True, wenn der Fremdschlüssel auf `id` der Zieltabelle zeigt.
     */
    private function hasForeignKey(string $table, string $column, string $foreignTable): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            $columns = $foreignKey['columns'] ?? [];
            $foreignColumns = $foreignKey['foreign_columns'] ?? [];
            $foreignKeyTable = $foreignKey['foreign_table'] ?? null;
            if ($columns === [$column]
                && $foreignColumns === ['id']
                && $foreignKeyTable === $foreignTable) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft, ob ein benannter Fremdschlüssel auf der Tabelle existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $constraintName  Name des Fremdschlüssels.
     * @return bool True, wenn der Constraint genau so benannt ist.
     */
    private function hasForeignConstraintName(string $table, string $constraintName): bool
    {
        foreach (Schema::getForeignKeys($table) as $foreignKey) {
            if (($foreignKey['name'] ?? null) === $constraintName) {
                return true;
            }
        }

        return false;
    }
}
