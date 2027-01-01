<?php

use App\Support\MorphMap;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Überführt historische FQCN-Morph-Typen in stabile Aliase und ergänzt Lookup-Indizes.
     */
    public function up(): void
    {
        $this->migrateMorphTypes(true);
        $this->ensureMorphIndex(
            'attachments',
            'attachable_type',
            'attachable_id',
            'legacy_morph_attachments_lookup_index'
        );
        $this->ensureMorphIndex(
            'comments',
            'commentable_type',
            'commentable_id',
            'legacy_morph_comments_lookup_index'
        );
    }

    /**
     * Stellt die historischen FQCN-Werte wieder her und entfernt die ergänzten Indizes.
     */
    public function down(): void
    {
        $this->migrateMorphTypes(false);
        $this->dropMorphIndex('attachments', 'legacy_morph_attachments_lookup_index');
        $this->dropMorphIndex('comments', 'legacy_morph_comments_lookup_index');
    }

    /**
     * Migriert die Morph-Typen der Anhänge, Kommentare und Upload-Sitzungen.
     *
     * @param  bool  $forward  True für FQCN-zu-Alias, false für Alias-zu-FQCN.
     */
    private function migrateMorphTypes(bool $forward): void
    {
        $targets = [
            ['attachments', 'attachable_type'],
            ['comments', 'commentable_type'],
            ['attachment_upload_sessions', 'attachable_type'],
        ];

        foreach ($targets as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }
            $types = DB::table($table)
                ->whereNotNull($column)
                ->select($column)
                ->distinct()
                ->orderBy($column)
                ->pluck($column)
                ->all();
            foreach ($types as $type) {
                if (! is_string($type)) {
                    continue;
                }
                $target = $forward ? MorphMap::normalizeType($type) : MorphMap::legacyTypeFor($type);
                if ($target !== null && $target !== $type) {
                    DB::table($table)
                        ->where($column, $type)
                        ->update([$column => $target]);
                }
            }
        }
    }

    /**
     * Legt einen zusammengesetzten Lookup-Index für polymorphe Zuordnungen an.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $typeColumn  Spalte mit dem Morph-Typ.
     * @param  string  $idColumn  Spalte mit der Ziel-ID.
     * @param  string  $indexName  Name des anzulegenden Lookup-Index.
     */
    private function ensureMorphIndex(string $table, string $typeColumn, string $idColumn, string $indexName): void
    {
        if (! Schema::hasTable($table)
            || $this->hasIndex($table, [$typeColumn, $idColumn])
            || $this->hasIndexName($table, $indexName)) {
            return;
        }
        Schema::table($table, static function (Blueprint $blueprint) use ($typeColumn, $idColumn, $indexName): void {
            $blueprint->index([$typeColumn, $idColumn], $indexName);
        });
    }

    /**
     * Entfernt den ergänzten Lookup-Index, sofern er vorhanden ist.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $indexName  Name des zu entfernenden Lookup-Index.
     */
    private function dropMorphIndex(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table) || ! $this->hasIndexName($table, $indexName)) {
            return;
        }
        Schema::table($table, static function (Blueprint $blueprint) use ($indexName): void {
            $blueprint->dropIndex($indexName);
        });
    }

    /**
     * Prüft, ob ein Index mit exakt diesem Namen existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  string  $indexName  Indexname.
     * @return bool True bei passendem Indexnamen.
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
     * Prüft, ob bereits ein Index mit exakt diesen Spalten existiert.
     *
     * @param  string  $table  Tabellenname.
     * @param  list<string>  $columns  Indexspalten.
     * @return bool True bei passendem Index.
     */
    private function hasIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
};
