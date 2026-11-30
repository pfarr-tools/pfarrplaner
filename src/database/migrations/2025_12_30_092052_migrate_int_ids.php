<?php

use App\Models\Service;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Migrate all "leftover" int(10) id columns to the future-safe and laravel-standard bigint(20)
 */
return new class extends Migration
{
    /** @var list<string> Tables whose legacy integer id columns are migrated. */
    protected array $concernsTables = [
        'absence_user',
        'absences',
        'approvals',
        'attachments',
        'baptisms',
        'cities',
        'city_day',
        'city_user',
        'comments',
        'funerals',
        'locations',
        'migrations',
        'parish_user',
        'parishes',
        'permissions',
        'replacement_user',
        'replacements',
        'roles',
        'service_groups',
        'service_service_group',
        'service_tag',
        'service_user',
        'services',
        'street_ranges',
        'subscriptions',
        'tags',
        'user_approver',
        'user_home',
        'user_settings',
        'users',
        'weddings',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // SQLite does not distinguish int/bigint and has no information_schema — nothing to do
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        // special case: locations: location_id could be 0 so far -> must be set to null for the constraint to work
        Service::withoutGlobalScopes()->where('location_id', 0)->update(['location_id' => null]);

        foreach ($this->concernsTables as $table) {
            $this->migrateIdFieldWithAllConstraints($table, 'unsignedBigInteger');
            $this->migrateUnconstrainedIdFields($table, 'unsignedBigInteger');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        foreach ($this->concernsTables as $table) {
            $this->migrateIdFieldWithAllConstraints($table, 'unsignedInteger');
        }
    }

    /**
     * @param  string  $table  Table name.\n     * @param  string  $column  Column name.\n     * @return bool
     */
    public function isColumnNullable(string $table, string $column): bool
    {
        $database = DB::getDatabaseName();

        return DB::table('information_schema.COLUMNS')
            ->where('TABLE_SCHEMA', $database)
            ->where('TABLE_NAME', $table)
            ->where('COLUMN_NAME', $column)
            ->value('IS_NULLABLE') === 'YES';
    }

    /**
     * Migrate an id column together with all foreign keys referencing it.
     *
     * @param  string  $tableName  Name of the table whose id column is migrated.
     * @param  string  $targetType  Blueprint column method for the target type.
     */
    protected function migrateIdFieldWithAllConstraints(string $tableName, string $targetType): void
    {
        $constraints = $this->foreignKeyColumnsReferencingTableId($tableName);
        // yields fk_table,fk_column,CONSTRAINT_NAME,DELETE_RULE,UPDATE_RULE

        // drop existing foreign keys
        foreach ($constraints as $c) {
            Schema::table($c->fk_table, function (Blueprint $t) use ($c) {
                $t->dropForeign($c->CONSTRAINT_NAME);
            });
        }

        // change child fields to correct type
        foreach ($constraints as $c) {
            Schema::table($c->fk_table, function (Blueprint $t) use ($c, $targetType) {
                /** @var ColumnDefinition $column */
                $column = $t->$targetType($c->fk_column);
                if ($this->isColumnNullable($c->fk_table, $c->fk_column)) {
                    $column->nullable()->change();
                } else {
                    $column->change();
                }
            });
        }

        // change id field to correct type (with auto-increment)
        Schema::table($tableName, function (Blueprint $t) use ($targetType) {
            /** @var ColumnDefinition $column */
            $column = $t->$targetType('id', true);
            $column->change();
        });

        // rebuild constraints from cached rules
        foreach ($constraints as $c) {
            Schema::table($c->fk_table, function (Blueprint $t) use ($c, $tableName) {
                $fk = $t->foreign($c->fk_column)->references('id')->on($tableName);

                if ($c->UPDATE_RULE === 'CASCADE') {
                    $fk->onUpdate('cascade');
                }

                if ($c->DELETE_RULE === 'CASCADE') {
                    $fk->onDelete('cascade');
                }
                if ($c->DELETE_RULE === 'SET NULL') {
                    $fk->nullOnDelete();
                }

            });
        }
    }

    /**
     * Fetch the foreign key columns referencing the id column of a table.
     *
     * @param  string  $table  Name of the referenced table.
     * @return array<int, object{fk_table: string, fk_column: string, DELETE_RULE: string, UPDATE_RULE: string, CONSTRAINT_NAME: string}> Rows with fk_table, fk_column, DELETE_RULE, UPDATE_RULE and CONSTRAINT_NAME.
     */
    public function foreignKeyColumnsReferencingTableId(string $table): array
    {
        $database = DB::getDatabaseName();

        /** @var array<int, object{fk_table: string, fk_column: string, DELETE_RULE: string, UPDATE_RULE: string, CONSTRAINT_NAME: string}> $constraints */
        $constraints = DB::table('information_schema.REFERENTIAL_CONSTRAINTS as rc')
            ->join('information_schema.KEY_COLUMN_USAGE as kcu', function (JoinClause $join) {
                $join->whereColumn('rc.CONSTRAINT_NAME', '=', 'kcu.CONSTRAINT_NAME')
                    ->whereColumn('rc.CONSTRAINT_SCHEMA', '=', 'kcu.TABLE_SCHEMA');
            })
            ->where('rc.CONSTRAINT_SCHEMA', $database)
            ->where('kcu.REFERENCED_TABLE_NAME', $table)
            ->where('kcu.REFERENCED_COLUMN_NAME', 'id')
            ->get([
                'kcu.TABLE_NAME as fk_table',
                'kcu.COLUMN_NAME as fk_column',
                'rc.DELETE_RULE',
                'rc.UPDATE_RULE',
                'rc.CONSTRAINT_NAME',
            ])
            ->toArray();

        return $constraints;
    }

    /**
     * @param  string  $tableName  Table name.\n     * @param  string  $targetType  Target column type.\n     * @return void
     */
    public function migrateUnconstrainedIdFields(string $tableName, string $targetType): void
    {
        $idFieldName = Str::singular($tableName).'_id';
        $fields = $this->findUnconstrainedForeignKeyColumns($idFieldName);
        foreach ($fields as $foreignTable => $foreignColumn) {

            // first delete orphans, otherwise constraint will fail
            DB::table($foreignTable.' as f')
                ->leftJoin($tableName.' as t', 't.id', '=', 'f.'.$idFieldName)
                ->whereNotNull('f.'.$idFieldName)
                ->whereNull('t.id')
                ->delete();

            Schema::table($foreignTable, function (Blueprint $t) use ($foreignTable, $foreignColumn, $tableName, $targetType) {
                /** @var ColumnDefinition $column */
                $column = $t->$targetType($foreignColumn);
                if ($this->isColumnNullable($foreignTable, $foreignColumn)) {
                    $column->nullable()->change();
                } else {
                    $column->change();
                }
                $t->foreign($foreignColumn)->references('id')->on($tableName)->cascadeOnDelete();
            });
        }
    }

    /**
     * Find very old foreign key columns without constraints.
     *
     * @param  string  $columnName  Name of the foreign key column to look for.
     * @return array<string, string> Map of table name to foreign key column name.
     */
    public function findUnconstrainedForeignKeyColumns(string $columnName): array
    {
        $database = DB::getDatabaseName();

        // Alle Spalten mit diesem Namen finden
        $columns = DB::table('information_schema.COLUMNS as c')
            ->leftJoin('information_schema.KEY_COLUMN_USAGE as k', function (JoinClause $join) {
                $join->whereColumn('k.TABLE_SCHEMA', '=', 'c.TABLE_SCHEMA')
                    ->whereColumn('k.TABLE_NAME', '=', 'c.TABLE_NAME')
                    ->whereColumn('k.COLUMN_NAME', '=', 'c.COLUMN_NAME')
                    ->whereNotNull('k.REFERENCED_TABLE_NAME'); // nur echte FKs
            })
            ->where('c.TABLE_SCHEMA', $database)
            ->where('c.COLUMN_NAME', $columnName)
            ->whereNull('k.CONSTRAINT_NAME') // kein FK vorhanden
            ->orderBy('c.TABLE_NAME')
            ->get(['c.TABLE_NAME', 'c.COLUMN_NAME']);

        // In gewünschtes Format: table => field
        $result = [];
        foreach ($columns as $col) {
            /** @var object{TABLE_NAME: string, COLUMN_NAME: string} $col */
            $result[$col->TABLE_NAME] = $col->COLUMN_NAME;
        }

        return $result;
    }
};
