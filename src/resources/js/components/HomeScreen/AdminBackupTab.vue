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
        <h3>Backup-Übersicht</h3>
        <p>
            Backups werden über <code>./planer backup</code> verwaltet. Mit
            <code>./planer backup status</code> wird die Übersicht aktualisiert.
        </p>
        <p v-if="!backups.length">
            Es liegt noch keine Backup-Übersicht vor. Führe
            <code>./planer backup status</code> aus, nachdem Backup-Ziele eingerichtet sind.
        </p>
        <template v-else>
            <p>
                Stand der Übersicht: {{ backupOverview.generatedAt ?? 'unbekannt' }}
                (Europe/Berlin)
            </p>
            <FakeTable
                :headers="[
                    'Ziel',
                    'Erreichbar',
                    'Gesund',
                    'Anzahl Backups',
                    'Neuestes Backup',
                    'Neueste Backup-ID',
                ]"
                :columns="[2, 2, 2, 2, 2, 2]"
                collapsed-header="Backups"
            >
                <div
                    v-for="backup in backupRows"
                    :key="backup.name"
                    class="row"
                >
                    <div class="col-md-2">
                        <strong>{{ backup.name }}</strong>
                        <br />
                        <small>
                            {{ backup.type || 'unbekannt' }} ·
                            {{ backup.destination || 'kein Ziel hinterlegt' }}
                        </small>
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
                        {{ backup.newest || 'Keine Backups vorhanden' }}
                    </div>
                    <div class="col-md-2">
                        {{ backup.newestBackupId || '–' }}
                    </div>
                </div>
            </FakeTable>
            <p class="small text-muted">
                „Gesund“ bedeutet: Ziel erreichbar und mindestens ein Snapshot vorhanden. Die
                vollständige Integritätsprüfung läuft mit
                <code>./planer backup verify</code>.
            </p>
        </template>
    </div>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import CheckedProcessItem from '../Ui/elements/CheckedProcessItem.vue'

/**
 * Status eines Backup-Ziels, wie er vom HomeScreen-Tab geliefert wird.
 *
 * @typedef {{
 *     name: string,
 *     type: string | null,
 *     enabled: boolean,
 *     required: boolean,
 *     destination: string | null,
 *     reachable: boolean,
 *     healthy: boolean,
 *     amount: number,
 *     newest: string | null,
 *     newestBackupId: string | null
 * }} BackupStatus
 */

/**
 * Metadata zur exportierten Backup-Übersicht.
 *
 * @typedef {{ generatedAt: string | null, hasStatus: boolean }} BackupOverview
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
        backupOverview: {
            /** @type { import('vue').PropType<unknown> } */
            type: Object,
            /**
             * Liefert eine Übersicht ohne Statusdatei als Standardwert.
             */
            default: () => ({ generatedAt: null, hasStatus: false }),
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
        backupRows() {
            return /** @type {BackupStatus[]} */ (/** @type {unknown} */ (this.backups))
        },
    },
}
</script>

<style scoped></style>
