<?php

/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

namespace App\Services;

/**
 * Contains the result counters of a role configuration synchronization.
 *
 * The counters are incremented while a synchronization runs, so they cannot be
 * readonly. Their storage is private and exposed through documented dynamic
 * properties; returning the storage by reference keeps both `$result->created++`
 * and `$result->changes[] = ...` working.
 *
 * @property int $created Number of records created.
 * @property int $updated Number of records updated.
 * @property int $unchanged Number of records already matching the configuration.
 * @property int $skipped Number of records intentionally left untouched.
 * @property list<string> $changes Human-readable changed records.
 */
class RoleConfigurationSyncResult
{
    /**
     * @var array{created: int, updated: int, unchanged: int, skipped: int, changes: list<string>}
     */
    private array $values;

    /**
     * Initialize the synchronization counters.
     *
     * @param  int  $created  Number of records created.
     * @param  int  $updated  Number of records updated.
     * @param  int  $unchanged  Number of records already matching the configuration.
     * @param  int  $skipped  Number of records intentionally left untouched.
     * @param  list<string>  $changes  Human-readable changed records.
     */
    public function __construct(
        int $created = 0,
        int $updated = 0,
        int $unchanged = 0,
        int $skipped = 0,
        array $changes = [],
    ) {
        $this->values = [
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'skipped' => $skipped,
            'changes' => $changes,
        ];
    }

    /**
     * Read a counter or the change list by reference so increments and appends work.
     *
     * @param  string  $name  Name of the documented result property.
     * @return mixed The stored value.
     */
    public function &__get(string $name): mixed
    {
        return $this->values[$name];
    }

    /**
     * Replace a counter or the complete change list.
     *
     * @param  string  $name  Name of the documented result property.
     * @param  mixed  $value  New value for the property.
     */
    public function __set(string $name, mixed $value): void
    {
        if (in_array($name, ['created', 'updated', 'unchanged', 'skipped'], true) && is_int($value)) {
            $this->values[$name] = $value;

            return;
        }
        if ($name === 'changes' && is_array($value)) {
            $changes = array_values(array_filter($value, is_string(...)));
            $this->values['changes'] = $changes;
        }
    }
}
