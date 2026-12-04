<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  - @version git: $Id$
  -
  -
  - Pfarrplaner is based on the Laravel framework (https://laravel.com).
  - This file may contain code created by Laravel's scaffolding functions.
  -
  - This program is free software: you can redistribute it and/or modify
  - it under the terms of the GNU General Public License as published by
  - the Free Software Foundation, either version 3 of the License, or
  - (at your option) any later version.
  -
  - This program is distributed in the hope that it will be useful,
  - but WITHOUT ANY WARRANTY; without even the implied warranty of
  - MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
  - GNU General Public License for more details.
  -
  - You should have received a copy of the GNU General Public License
  - along with this program.  If not, see <http://www.gnu.org/licenses/>.
  -->

<template>
    <div class="admin-backup-tab">
        <h3>Backup Status</h3>
        <p v-if="!backups.length">
            Backups werden über <code>./planer backup</code> verwaltet. Verwende
            <code>targets</code>, <code>list</code> und <code>verify</code> für Status und
            Prüfungen.
        </p>
        <FakeTable
            v-else
            :headers="[
                'Ziel',
                'Erreichbar',
                'Gesund',
                'Anzahl Backups',
                'Neuestes Backup',
                'Benötigter Speicherplatz',
            ]"
            :columns="[2, 2, 2, 2, 2, 2]"
            collapsed-header="Backups"
        >
            <div
                v-for="backup in backupStatuses"
                :key="backup.disk"
                class="row"
            >
                <div class="col-md-2">
                    <CheckedProcessItem
                        :check="backup.diskCheck"
                        :positive="backup.disk"
                        :negative="backup.disk"
                    />
                </div>
                <div class="col-md-2">
                    <CheckedProcessItem
                        :check="backup.reachable"
                        positive="online"
                        negative="offline"
                    />
                </div>
                <div class="col-md-2">
                    <CheckedProcessItem
                        :check="backup.healthy"
                        positive="gesund"
                        negative="ungesund"
                    />
                </div>
                <div class="col-md-2">
                    {{ backup.amount }}
                </div>
                <div class="col-md-2">
                    {{ backup.newest }}
                </div>
                <div class="col-md-2">
                    {{ backup.usedStorage }}
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import CheckedProcessItem from '../Ui/elements/CheckedProcessItem.vue'

/**
 * Status eines Backup-Ziels, wie er vom HomeScreen-Tab geliefert wird.
 *
 * @typedef {{
 *     disk: string,
 *     diskCheck: boolean,
 *     reachable: boolean,
 *     healthy: boolean,
 *     amount: number | string,
 *     newest: string | null,
 *     usedStorage: string | null
 * }} BackupStatus
 */

export default {
    name: 'AdminBackupTab',
    components: { CheckedProcessItem, FakeTable },
    props: {
        backups: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        return {}
    },
    computed: {
        /**
         * Liefert die Backup-Statuseinträge mit ihrer dokumentierten Struktur.
         *
         * @returns {BackupStatus[]} Typisierte Backup-Statuseinträge.
         */
        backupStatuses() {
            return /** @type {BackupStatus[]} */ (/** @type {unknown} */ (this.backups))
        },
    },
}
</script>

<style scoped></style>
