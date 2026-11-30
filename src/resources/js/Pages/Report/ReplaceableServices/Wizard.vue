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
    <admin-layout :title="'Vertretungen für ' + userName + ' bearbeiten'">
        <template #after-flash>
            <div
                v-if="saving"
                class="alert alert-warning"
            >
                Änderungen werden gespeichert ... <span class="mdi mdi-spin mdi-loading" />
            </div>
            <div
                v-if="saved"
                class="alert alert-success"
            >
                <span class="mdi mdi-check" /> Änderungen wurden automatisch gespeichert.
            </div>
        </template>
        <Dataset
            ref="ds"
            :ds-data="myServices"
            ds-sort-by="date"
        >
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Gottesdienst</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row, rowIndex }">
                                    <tr>
                                        <td>
                                            <div class="pb-1 text-bold">
                                                {{ row.service.titleText }}
                                            </div>
                                            {{ moment(row.service.date).format('DD.MM.YYYY') }},
                                            {{ row.service.timeText }} <br />{{
                                                row.service.locationText
                                            }}
                                        </td>
                                        <td>
                                            <PeopleSelect
                                                v-model="row.service.ministries[row.category]"
                                                :label="ministryText(row.category)"
                                                :people="people"
                                                :teams="typedTeams"
                                                :include-teams-from-city="row.service.city"
                                                :city="row.service.city"
                                                @input="updateService(row.service, row.category)"
                                            />
                                        </td>
                                        <td>
                                            <NavButton
                                                class="btn-sm"
                                                type="primary"
                                                icon="mdi mdi-pencil"
                                                force-no-text
                                                force-icon
                                                title="Gottesdienst bearbeiten"
                                                :href="route('service.edit', row.service)"
                                            />
                                            <NavButton
                                                class="btn-sm"
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                force-no-text
                                                force-icon
                                                title="Gottesdienst löschen"
                                                @click="deleteService(row, rowIndex)"
                                            />
                                        </td>
                                    </tr>
                                </template>
                                <template #noDataFound>
                                    <div class="col-md-12 pt-2">
                                        <p class="text-center">No results found</p>
                                    </div>
                                </template>
                            </DatasetItem>
                        </table>
                    </div>
                </div>
            </div>
            <div
                class="d-flex flex-md-row flex-column justify-content-between align-items-center border-top pt-2"
            >
                <DatasetInfo class="mb-2 mb-md-0" />
                <DatasetShow
                    class="mb-2 mb-md-0"
                    :ds-show-entries="showEntries"
                />
                <DatasetPager />
            </div>
        </Dataset>
    </admin-layout>
</template>

import FormGroup from "../../../components/Ui/forms/FormGroup.vue"; import FormSelectize from
"../../../components/Ui/forms/FormSelectize.vue"; import NavButton from
"../../../components/Ui/buttons/NavButton.vue"; import LocationSelect from
"../../../components/Ui/elements/LocationSelect.vue"; import FormInput from
"../../../components/Ui/forms/FormInput.vue"; import {Dataset, DatasetItem, DatasetSearch} from
"vue-dataset"; import DatasetInfo from "../../../components/Ui/dataset/DatasetInfo.vue"; import
DatasetPager from "../../../components/Ui/dataset/DatasetPager.vue"; import DatasetShow from
"../../../components/Ui/dataset/DatasetShow.vue"; import FormBibleReferenceInput from
"../../../components/Ui/forms/FormBibleReferenceInput.vue"; import FormDatePicker from
"../../../components/Ui/forms/FormDatePicker.vue";

<script>
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import { Dataset, DatasetItem } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
const axios = window.axios
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'

/**
 * @typedef {Object} WizardService
 * @property {Record<string, unknown[]>} ministries Zugeordnete Personen je Dienst.
 * @property {unknown[]} [pastors] Pfarrer des Gottesdienstes.
 * @property {unknown[]} [organists] Organisten des Gottesdienstes.
 * @property {unknown[]} [sacristans] Küster des Gottesdienstes.
 * @property {Record<string, unknown[]>} ministriesByCategory Personen nach Dienstschlüssel.
 */

/**
 * @typedef {Object} WizardRow
 * @property {string} category Dienst-Schlüssel der Zeile.
 * @property {WizardService} service Gottesdienst der Zeile.
 */

export default {
    name: 'Wizard',
    components: {
        PeopleSelect,
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetShow,
    },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        services: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        ministries: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        people: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        teams: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const myServices = /** @type {WizardRow[]} */ (this.services)
        const basicMinistryKeys = {
            P: 'pastors',
            O: 'organists',
            M: 'sacristans',
            A: 'otherParticipants',
        }
        for (const myServiceId in myServices) {
            const currentRow = myServices[myServiceId]
            if (!currentRow) continue
            currentRow.service.ministries = {}
            currentRow.service.ministries[currentRow.category] =
                this['getMembers']?.(currentRow) ?? []
        }

        return {
            showEntries: 25,
            basicMinistryKeys,
            saving: false,
            saved: false,
            myServices,
            apiToken: pageProps.currentUser.data.api_token,
        }
    },
    computed: {
        /**
         * Liefert den Anzeigenamen des bearbeiteten Benutzers.
         *
         * @returns {string} Anzeigename.
         */
        userName() {
            return /** @type {string} */ (this.user['name'])
        },
        /**
         * Stellt die Teams in der von PeopleSelect erwarteten Form bereit.
         *
         * @returns {unknown[]} Verfügbare Teams.
         */
        typedTeams() {
            return /** @type {unknown[]} */ (/** @type {unknown} */ (this.teams))
        },
    },
    methods: {
        /**
         * Liefert die Beschriftung eines Dienstes.
         *
         * @param {string} category Dienst-Schlüssel.
         * @returns {string} Beschriftung des Dienstes.
         */
        ministryText(/** @type {string} */ category) {
            return /** @type {string} */ (this.ministries[category]) || category
        },
        /**
         * Liefert die einem Gottesdienst in einer Kategorie zugeordneten Personen.
         *
         * @param {{
         *   category: string,
         *   service: {
         *     pastors?: unknown[],
         *     organists?: unknown[],
         *     sacristans?: unknown[],
         *     ministriesByCategory: Record<string, unknown[]>
         *   }
         * }} row Tabellenzeile.
         * @returns {unknown[]} Zugeordnete Personen.
         */
        getMembers(row) {
            switch (row.category) {
                case 'P':
                    return row.service.pastors || []
                case 'O':
                    return row.service.organists || []
                case 'M':
                    return row.service.sacristans || []
            }
            return row.service.ministriesByCategory[row.category] || []
        },
        /**
         * Speichert die geänderten Dienste eines Gottesdienstes.
         *
         * @param {Record<string, unknown>} service Zu speichernder Gottesdienst.
         * @param {string} _category Dienst-Schlüssel.
         * @returns {void}
         */
        updateService(service, /** @type {string} */ _category) {
            axios.post(route('inputs.save', { input: 'planning' }), service).then(() => {
                this.saving = false
                this.saved = true
                this.$forceUpdate()
            })
        },
        /**
         * Verschiebt einen Gottesdienst in den Papierkorb.
         *
         * @param {{ service: { slug: string } }} row Tabellenzeile.
         * @param {number} rowIndex Index der Zeile.
         * @returns {void}
         */
        deleteService(row, rowIndex) {
            if (
                !confirm(
                    'Willst du den gewählten Gottesdienst wirklich in den Papierkorb verschieben? Du kannst ihn dort später wiederherstellen.',
                )
            )
                return
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            api.delete(
                route('api.service.destroy', {
                    service: row.service.slug,
                }),
            ).then(() => {
                console.log('rowIndex', rowIndex)
                this.myServices.splice(rowIndex, 1)
                this.$forceUpdate()
            })
        },
    },
}
</script>

<style scoped></style>
