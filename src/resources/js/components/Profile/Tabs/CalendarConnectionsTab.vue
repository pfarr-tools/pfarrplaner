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
    <div class="calendar-connections-tab">
        <div
            v-if="calendarConnections.length == 0"
            class="alert alert-info"
        >
            Du hast noch keine externen Kalender verbunden.
        </div>
        <div class="alert alert-info">
            Um einen Kalender mit Outlook zu verbinden, wird das kostenlose Outlook-Addin
            <i>Outlook CalDav Synchronizer</i> benötigt. Du kannst es
            <a
                href="http://caldavsynchronizer.org/download-2/"
                target="_blank"
                >hier herunterladen</a
            >.
            <a href="/docs/Eine%20Kalenderverbindung%20mit%20Outlook%20einrichten.pdf">Hier</a>
            findest du eine Anleitung zum Einrichten der Verbindung in Outlook.
            <p class="mb-0">
                Für die CalDAV-Anmeldung verwendest du deine E-Mail-Adresse und ein persönliches
                Token aus der <a :href="route('tokens.index')">Tokenverwaltung</a> als Passwort.
            </p>
        </div>
        <div class="mb-2">
            <inertia-link
                v-if="createRoute"
                class="btn btn-light"
                title="Neuen Kalender verbinden"
                :href="createRoute"
            >
                <span class="d-inline d-md-none mdi mdi-calendar-plus" /><span
                    class="d-none d-md-inline"
                    >Neue Verbindung anlegen</span
                >
            </inertia-link>
            <button
                v-else
                class="btn btn-light"
                title="Neue Kalenderverbindungen sind in dieser Installation nicht freigeschaltet"
                disabled
            >
                <span class="d-inline d-md-none mdi mdi-calendar-plus" /><span
                    class="d-none d-md-inline"
                    >Neue Verbindung anlegen</span
                >
            </button>
        </div>
        <FakeTable
            v-if="calendarConnections.length > 0"
            :columns="[5, 5, 2]"
            collapsed-header="Kalender"
            :headers="['Titel', 'URL', '']"
        >
            <div
                v-for="(calendarConnection, key) in calendarConnections"
                :key="key"
                class="row p-1"
            >
                <div class="col-md-5">
                    {{ calendarConnection.title }}
                </div>
                <div class="col-md-5">
                    <CopyableCode :content="calendarConnection.uri ?? null" />
                </div>
                <div class="col-md-2 text-end">
                    <button
                        class="btn btn-primary btn-sm"
                        title="Verbindung bearbeiten"
                        @click="editConnection(calendarConnection)"
                    >
                        <span class="mdi mdi-pencil" />
                    </button>
                    <button
                        class="btn btn-danger btn-sm"
                        title="Verbindung löschen"
                        @click="deleteConnection(calendarConnection)"
                    >
                        <span class="mdi mdi-delete" />
                    </button>
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import FakeTable from '../../Ui/FakeTable.vue'
import CopyableCode from '../../Ui/CopyableCode.vue'

/**
 * @typedef {Object} CalendarConnection
 * @property {number} id Nummer der Kalenderverbindung.
 * @property {string} [title] Anzeigename der Verbindung.
 * @property {string} [uri] CalDAV-URL der Verbindung.
 */

export default {
    name: 'CalendarConnectionsTab',
    components: { CopyableCode, FakeTable },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        calendarConnections: {
            /** @type {import('vue').PropType<CalendarConnection[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Kalenderverbindungen.
             */
            default: () => [],
        },
    },
    computed: {
        /**
         * Ermittelt die Route zum Anlegen einer Verbindung, sofern sie existiert.
         *
         * @returns {string | null} URL der Route.
         */
        createRoute() {
            const ziggy = /** @type {typeof route & (() => { has: (name: string) => boolean })} */ (
                route
            )
            return ziggy().has('calendarConnection.create')
                ? route('calendarConnection.create')
                : null
        },
    },
    methods: {
        /**
         * Öffnet den Editor für eine Kalenderverbindung.
         *
         * @param {CalendarConnection} calendarConnection Zu bearbeitende Verbindung.
         * @returns {void}
         */
        editConnection(calendarConnection) {
            this.$inertia.get(route('calendarConnection.edit', [calendarConnection.id]))
        },
        /**
         * Löscht eine Kalenderverbindung nach Rückfrage.
         *
         * @param {CalendarConnection} calendarConnection Zu löschende Verbindung.
         * @returns {void}
         */
        deleteConnection(calendarConnection) {
            if (confirm('Willst du diese Verbindung wirklich löschen?')) {
                this.$inertia.delete(route('calendarConnection.destroy', [calendarConnection.id]))
            }
        },
    },
}
</script>

<style scoped>
.alert-info a,
.alert-info a:visited,
.alert-info a:focus {
    color: black;
}
</style>
