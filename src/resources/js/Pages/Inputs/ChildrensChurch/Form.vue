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
    <admin-layout title="Plan für die Kinderkirche">
        <template #after-flash>
            <div
                v-if="serviceSlugs.length - serviceLoaded > 0"
                class="alert alert-info"
            >
                Daten für {{ serviceSlugs.length - serviceLoaded }} Gottesdienste werden geladen...
            </div>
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
        <div v-if="serviceSlugs.length - serviceLoaded == 0">
            <Dataset
                :ds-data="services"
                ds-sort-by="date"
            >
                <div class="row">
                    <div class="col-md-12">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover d-md-table">
                                <thead>
                                    <tr>
                                        <th />
                                        <th>Gottesdienst</th>
                                        <th>Ort der Kinderkirche</th>
                                        <th>Abweichend Uhrzeit</th>
                                        <th>Lektion</th>
                                        <th>Mitarbeiter</th>
                                    </tr>
                                </thead>
                                <DatasetItem tag="tbody">
                                    <template #default="{ row, rowIndex }">
                                        <tr :key="rowIndex">
                                            <td>
                                                <FormCheck
                                                    v-model="row.cc"
                                                    title="Kinderkirche findet statt "
                                                    @input="saveService(row.slug, row)"
                                                />
                                            </td>
                                            <td :class="row.cc ? '' : 'text-muted'">
                                                {{ moment(row.date).format('DD.MM.YYYY') }},
                                                {{ row.timeText }}<br />
                                                {{ row.locationText }}
                                                <div>
                                                    <span class="badge bg-secondary">{{
                                                        row.city.name
                                                    }}</span>
                                                </div>
                                                <div>
                                                    <NavButton
                                                        type="primary"
                                                        icon="mdi mdi-pencil"
                                                        force-icon
                                                        class="btn-sm"
                                                        force-no-text
                                                        title="Gottesdienst bearbeiten (in neuem Tab)"
                                                        @click="editService(row)"
                                                    >
                                                        Bearbeiten
                                                    </NavButton>
                                                </div>
                                            </td>
                                            <td
                                                v-if="!row.cc"
                                                colspan="4"
                                                class="text-muted"
                                            >
                                                Es findet keine Kinderkirche statt.
                                            </td>
                                            <td v-if="row.cc">
                                                <FormInput
                                                    v-model="row.cc_location"
                                                    @input="serviceChanged(component, row)"
                                                />
                                            </td>
                                            <td v-if="row.cc">
                                                <FormInput
                                                    v-model="row.cc_alt_time"
                                                    @input="serviceChanged(component, row)"
                                                />
                                            </td>
                                            <td v-if="row.cc">
                                                <FormInput
                                                    v-model="row.cc_lesson"
                                                    @input="serviceChanged(component, row)"
                                                />
                                            </td>
                                            <td v-if="row.cc">
                                                <FormInput
                                                    v-model="row.cc_staff"
                                                    @input="serviceChanged(component, row)"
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
        </div>
    </admin-layout>
</template>

<script>
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import { Dataset, DatasetItem } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import __ from 'lodash'

export default {
    name: 'ChildrensChurchForm',
    components: {
        FormInput,
        FormCheck,
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetShow,
    },
    props: {
        serviceSlugs: {
            /** @type {import('vue').PropType<string[]>} */
            type: Array,
            required: true,
        },
        users: {
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        ministries: {
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        teams: {
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        return {
            serviceLoaded: 0,
            services: /** @type {import('../Types/PageTypes').ServiceRecord[]} */ ([]),
            saving: false,
            saved: false,
            showEntries: 25,
            component: this,
        }
    },
    created() {
        this.serviceSlugs.forEach((slug) => {
            if (slug) {
                window.axios.get(route('service.data', { service: slug })).then((response) => {
                    this.services.push(response.data)
                    this.services = __.orderBy(this.services, ['date'], ['asc'])
                    this.serviceLoaded++
                })
            } else {
                this.serviceLoaded++
            }
        })
    },
    methods: {
        serviceChanged: __.debounce((component, service) => {
            component.saveService(service.slug, service)
        }, 1000),
        /**
         * Speichert die Kinderkirche-Daten eines Gottesdienstes.
         *
         * @param {string} slug Slug des Gottesdienstes.
         * @param {import('../Types/PageTypes').ServiceRecord} service Zu speichernder Gottesdienst.
         * @returns {void}
         */
        saveService(slug, service) {
            this.saved = false
            this.saving = true
            this.$forceUpdate()

            window.axios
                .post(route('inputs.save', { input: 'childrensChurch' }), service)
                .then(() => {
                    this.saving = false
                    this.saved = true
                    this.$forceUpdate()
                })
        },
        /**
         * Öffnet den Gottesdienst im Editor.
         *
         * @param {import('../Types/PageTypes').ServiceRecord} service Zu bearbeitender Gottesdienst.
         * @returns {void}
         */
        editService(service) {
            window.open(route('service.edit', { service: service.slug }))
        },
    },
}
</script>

<style scoped>
.alert.alert-success {
    animation: fadeOut 5s forwards;
}
</style>
