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

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bereinigt doppelte Legacy-Pivotzeilen und ergänzt eindeutige Constraints.
 */
class LegacyPivotConstraintService
{
    /** @var array<string, list<string>> Pivot-Tabellen und ihre Schlüsselspalten. */
    private const PIVOTS = [
        'city_user' => ['city_id', 'user_id'],
        'parish_user' => ['parish_id', 'user_id'],
        'pool_user' => ['pool_id', 'user_id'],
        'city_pool' => ['city_id', 'pool_id'],
        'calendar_connection_city' => ['calendar_connection_id', 'city_id'],
    ];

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
     * @param  list<string>  $columns  Schlüsselspalten.
     */
    private function deduplicate(string $table, array $columns): int
    {
        $removed = 0;
        $query = DB::table($table)->select($columns)->groupBy($columns)->havingRaw('COUNT(*) > 1');
        foreach ($query->get() as $group) {
            $rows = DB::table($table);
            foreach ($columns as $column) {
                $value = $group->{$column};
                if (is_scalar($value)) {
                    $rows->where($column, $value);
                }
            }
            $ids = $rows->orderBy('id')->pluck('id')->all();
            $keep = $ids[0] ?? null;
            foreach ($ids as $id) {
                if (! is_scalar($id) || $id === $keep) {
                    continue;
                }
                $removed += DB::table($table)->where('id', $id)->delete();
            }
        }

        return $removed;
    }

    /**
     * @param  list<string>  $columns  Schlüsselspalten.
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
}
