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
    <div class="absences-tab">
        <h2>Urlaubsanträge</h2>
        <div>
            <a
                class="btn btn-primary"
                :href="route('absences.index')"
                title="Urlaubskalender öffnen"
                >Urlaubskalender öffnen</a
            >
        </div>
        <hr />
        <div
            v-if="check.length == 0 && approve.length == 0"
            class="alert alert-info"
        >
            Zur Zeit gibt es keine zu bearbeitenden. Urlaubsanträge.
        </div>
        <div v-else>
            <div v-if="check.length > 0">
                <h3>Zur Überprüfung</h3>
                <FakeTable
                    :columns="[3, 3, 3, 3]"
                    :headers="['Benutzer', 'Beschreibung', '', '']"
                    collapsed-header="Abwesenheiten"
                >
                    <div
                        v-for="absence in myCheckableAbsences"
                        :key="absence.id"
                        class="row mb-3 p-1"
                    >
                        <div class="col-md-3">
                            <b>{{ absence.user.name }}</b
                            ><br />
                            vom {{ moment(absence.updated_at).locale('de').format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-3">
                            <b>{{ absence.reason }}</b
                            ><br />
                            {{ moment(absence.from).locale('de').format('DD.MM.YYYY') }} -
                            {{ moment(absence.to).locale('de').format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-3" />
                        <div class="col-md-3 text-end">
                            <NavButton
                                v-if="!absence.checking"
                                type="success"
                                icon="mdi mdi-check"
                                title="Als überprüft markieren"
                                force-icon
                                @click="checkAbsence(absence)"
                            />
                            <span
                                v-else
                                class="mdi mdi-spin mdi-loading"
                                title="Wird als überprüft markiert..."
                            />
                            <NavButton
                                type="primary"
                                icon="mdi mdi-pencil"
                                title="Zur Überprüfung des Antrags"
                                force-icon
                                @click="editAbsence(absence)"
                            />
                            <NavButton
                                type="danger"
                                icon="mdi mdi-delete"
                                title="Antrag kommentarlos löschen"
                                force-icon
                                @click="deleteAbsence(absence)"
                            />
                        </div>
                    </div>
                </FakeTable>
            </div>
            <div v-if="approve.length > 0">
                <hr v-if="check.length > 0" />
                <h3>Zur Genehmigung</h3>
                <FakeTable
                    :columns="[3, 3, 3, 3]"
                    :headers="['Benutzer', 'Beschreibung', 'Status', '']"
                    collapsed-header="Abwesenheiten"
                >
                    <div
                        v-for="absence in myApprovableAbsences"
                        :key="absence.id"
                        class="row mb-3 p-1"
                    >
                        <div class="col-md-3">
                            <b>{{ absence.user.name }}</b
                            ><br />
                            vom {{ moment(absence.updated_at).locale('de').format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-3">
                            <b>{{ absence.reason }}</b
                            ><br />
                            {{ moment(absence.from).locale('de').format('DD.MM.YYYY') }} -
                            {{ moment(absence.to).locale('de').format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-3">
                            <CheckedProcessItem :check="true">
                                <template #positive>
                                    Überprüft
                                    <span v-if="absence.checked_at">
                                        am
                                        {{
                                            moment(absence.checked_at)
                                                .locale('de')
                                                .format('DD.MM.YYYY')
                                        }}
                                        um
                                        {{
                                            moment(absence.checked_at).locale('de').format('HH:MM')
                                        }}
                                        Uhr
                                    </span>
                                    <span v-if="absence.checked_by"
                                        >von {{ absence.checked_by.name }}</span
                                    >
                                </template>
                            </CheckedProcessItem>
                        </div>
                        <div class="col-md-3 text-end">
                            <NavButton
                                v-if="!absence.approving"
                                type="success"
                                icon="mdi mdi-check"
                                title="Als genehmigt markieren"
                                force-icon
                                @click="approveAbsence(absence)"
                            />
                            <span
                                v-else
                                class="mdi mdi-spin mdi-loading"
                                title="Wird als genehmigt markiert..."
                            />
                            <NavButton
                                type="primary"
                                icon="mdi mdi-pencil"
                                title="Zur Genehmigung des Antrags"
                                force-icon
                                @click="editAbsence(absence)"
                            />
                        </div>
                    </div>
                </FakeTable>
            </div>
        </div>
    </div>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import NavButton from '../Ui/buttons/NavButton.vue'
import CheckedProcessItem from '../Ui/elements/CheckedProcessItem.vue'

export default {
    name: 'AbsenceRequestsTab',
    components: { CheckedProcessItem, NavButton, FakeTable },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        description: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        settings: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        check: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').AbsenceRequest[]>} */
            type: Array,

            /**
             * Standardwert für die Liste der zu prüfenden Abwesenheitsanträge.
             */
            default: () => [],
        },
        approve: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').AbsenceRequest[]>} */
            type: Array,

            /**
             * Standardwert für die Liste der zu genehmigenden Abwesenheitsanträge.
             */
            default: () => [],
        },
        count: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
        config: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        const myCheckableAbsences = this.check
        const myApprovableAbsences = this.approve

        myCheckableAbsences.forEach((absence) => {
            absence.checking = false
        })
        myApprovableAbsences.forEach((absence) => {
            absence.approving = false
        })

        return {
            myCheckableAbsences,
            myApprovableAbsences,
        }
    },
    methods: {
        /**
         * Stellt den cookie-authentifizierten HTTP-Client des API-Mixins bereit.
         *
         * @returns {import('axios').AxiosInstance} Authentifizierter HTTP-Client.
         */
        apiClient() {
            return /** @type {import('../Calendar/calendarTypes').CalendarApiClient} */ (
                /** @type {unknown} */ (this.$api)
            )()
        },
        /**
         * Markiert einen Urlaubsantrag als in Prüfung.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Zu prüfender Antrag.
         * @returns {void}
         */
        checkAbsence(absence) {
            absence.checking = true
            this.forceChecked(absence)
        },
        /**
         * Markiert einen Urlaubsantrag als in Genehmigung.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Zu genehmigender Antrag.
         * @returns {void}
         */
        approveAbsence(absence) {
            absence.approving = true
            this.forceApproved(absence)
        },
        /**
         * Öffnet die Bearbeitung eines Urlaubsantrags.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Antrag.
         * @returns {void}
         */
        editAbsence(absence) {
            this.$inertia.get(route('absence.edit', [absence.id]))
        },
        /**
         * Löscht einen Urlaubsantrag nach Rückfrage.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Antrag.
         * @returns {void}
         */
        deleteAbsence(absence) {
            if (
                !confirm(
                    'Willst du diesen Abwesenheitseintrag wirklich in den Papierkorb verschieben? Du kannst ihn dort später wiederherstellen.',
                )
            )
                return
            this.apiClient()
                .delete(
                    route('api.absence.destroy', {
                        absence: absence.id,
                    }),
                )
                .then((_response) => {
                    this.myCheckableAbsences = this.myCheckableAbsences.filter(
                        (item) => String(item.id) !== String(absence.id),
                    )
                    this.myApprovableAbsences = this.myApprovableAbsences.filter(
                        (item) => String(item.id) !== String(absence.id),
                    )
                })
        },
        /**
         * Setzt den Prüfstatus eines Antrags serverseitig.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Antrag.
         * @returns {void}
         */
        forceChecked(absence) {
            this.apiClient()
                .post(
                    route('api.absence.set-checked', {
                        absence: absence.id,
                    }),
                )
                .then((_response) => {
                    this.myCheckableAbsences = this.myCheckableAbsences.filter(
                        (item) => String(item.id) !== String(absence.id),
                    )
                })
        },
        /**
         * Setzt den Genehmigungsstatus eines Antrags serverseitig.
         *
         * @param {import('./homeScreenTypes').AbsenceRequest} absence Antrag.
         * @returns {void}
         */
        forceApproved(absence) {
            this.apiClient()
                .post(
                    route('api.absence.set-approved', {
                        absence: absence.id,
                    }),
                )
                .then((_response) => {
                    this.myApprovableAbsences = this.myApprovableAbsences.filter(
                        (item) => String(item.id) !== String(absence.id),
                    )
                })
        },
    },
}
</script>

<style scoped></style>
