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
    <admin-layout title="Mehrere Gottesdienste anlegen">
        <template #navbar-left>
            <nav-button
                type="primary"
                title="Gottesdienste anlegen"
                icon="mdi mdi-table"
                @click="createServices"
                >Anlegen
            </nav-button>
        </template>
        <div class="row">
            <div class="col-md-3">
                <location-select
                    label="Gottesdienste an folgendem Ort anlegen"
                    :locations="locations"
                    v-model="setup.location"
                    @input="serviceList"
                    use-input
                />
            </div>
            <div class="col-md-3">
                <div v-if="eventTypes[location.city_id]">
                    <form-selectize
                        label="KonfiApp"
                        :options="eventTypes[location.city_id].types"
                        v-model="setup.eventType"
                    />
                </div>
            </div>
            <div class="col-md-6">
                <form-input
                    label="Abweichender Titel"
                    v-model="setup.title"
                    @input="serviceList"
                />
            </div>
        </div>
        <div class="row">
            <div class="col-md-3">
                <date-range-input
                    label="Zeitraum"
                    :model-value="dateRange"
                    @update:modelValue="onDateRangeChange"
                />
            </div>
            <div class="col-md-3">
                <form-input
                    label="Uhrzeit"
                    type="time"
                    v-model="setup.time"
                />
            </div>
            <div class="col-md-3">
                <form-selectize
                    label="Wochentag"
                    :options="weekDays"
                    v-model="setup.weekDay"
                    @input="serviceList"
                />
            </div>
            <div class="col-md-3">
                <form-group label="Rhythmus (jede ... Woche)">
                    <input
                        class="mx-1 form-control"
                        type="number"
                        v-model="setup.rhythm"
                        size="4"
                        @input="serviceList"
                    />
                </form-group>
            </div>
        </div>
        <div v-if="!computing">
            <hr />
            <dataset
                v-slot="{ ds }"
                ref="ds"
                :ds-data="services"
                ds-sort-by="date"
            >
                <div class="row">
                    <div class="col-md-12">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover d-md-table">
                                <thead>
                                    <tr>
                                        <th>Datum</th>
                                        <th>Uhrzeit</th>
                                        <th>Kirche</th>
                                        <th></th>
                                    </tr>
                                </thead>
                                <dataset-item tag="tbody">
                                    <template #default="{ row, rowIndex }">
                                        <tr>
                                            <td>
                                                {{ row.date.format('DD.MM.YYYY') }} (KW
                                                {{ String(row.date.isoWeek()).padStart(2, '0') }})
                                            </td>
                                            <td>
                                                <form-input
                                                    type="time"
                                                    v-model="row.time"
                                                    :key="computeCounter"
                                                />
                                            </td>
                                            <td>
                                                {{ row.locationText }}
                                            </td>
                                            <td>
                                                <nav-button
                                                    class="btn-sm"
                                                    type="danger"
                                                    icon="mdi mdi-delete"
                                                    force-no-text
                                                    force-icon
                                                    title="Reihe löschen"
                                                    @click="deleteRow(rowIndex)"
                                                ></nav-button>
                                            </td>
                                        </tr>
                                    </template>
                                    <template #noDataFound>
                                        <div class="col-md-12 pt-2">
                                            <p class="text-center">No results found</p>
                                        </div>
                                    </template>
                                </dataset-item>
                            </table>
                        </div>
                    </div>
                </div>
                <div
                    class="d-flex flex-md-row flex-column justify-content-between align-items-center border-top pt-2"
                >
                    <dataset-info class="mb-2 mb-md-0" />
                    <dataset-show
                        class="mb-2 mb-md-0"
                        :ds-show-entries="showEntries"
                    />
                    <dataset-pager />
                </div>
            </dataset>
        </div>
    </admin-layout>
</template>

<script>
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import FormBibleReferenceInput from '../../../components/Ui/forms/FormBibleReferenceInput.vue'
import DateRangeInput from '../../../components/Ui/elements/DateRangeInput.vue'

export default {
    name: 'Setup',
    components: {
        DateRangeInput,
        FormBibleReferenceInput,
        FormInput,
        LocationSelect,
        NavButton,
        FormSelectize,
        FormGroup,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    props: {
        cities: {},
        locations: {
            /** @type {import('vue').PropType<import('../Types/PageTypes').LocationRecord[]>} */
            type: Array,
            required: true,
        },
        eventTypes: {
            /** @type {import('vue').PropType<Record<string, { types: string[] }>>} */
            type: Object,
            required: true,
        },
    },
    mounted() {
        this.serviceList()
    },
    computed: {
        location() {
            return this.locations.filter((item) => {
                return item.id == this.setup.location
            })[0]
        },
        startDate() {
            return moment(this.setup.from)
        },
        endDate() {
            return moment(this.setup.to)
        },
        dateRange() {
            return [
                this.setup.from ? moment(this.setup.from).toDate() : null,
                this.setup.to ? moment(this.setup.to).toDate() : null,
            ]
        },
    },
    data() {
        return {
            myDatePickerConfig: {
                locale: 'de',
                format: 'DD.MM.YYYY',
                showClear: true,
            },
            showEntries: 25,
            computing: false,
            computeCounter: 0,
            setup: {
                from: moment().startOf('year').toISOString(),
                to: moment().endOf('year').toISOString(),
                location: this.locations.length ? this.locations[0].id : null,
                time:
                    this.locations.length && this.locations[0].default_time
                        ? this.locations[0].default_time.substr(0, 5)
                        : '',
                title: '',
                rhythm: 1,
                weekDay: 0,
                eventType: this.locations[0].city.konfiapp_default_type || null,
            },
            weekDays: [
                { id: 0, name: 'Sonntag' },
                { id: 1, name: 'Montag' },
                { id: 2, name: 'Dienstag' },
                { id: 3, name: 'Mittwoch' },
                { id: 4, name: 'Donnerstag' },
                { id: 5, name: 'Freitag' },
                { id: 6, name: 'Samstag' },
            ],
            services: /** @type {import('../Types/PageTypes').GeneratedService[]} */ ([]),
        }
    },
    watch: {
        'setup.location': function (newLocation) {
            this.setup.time = this.defaultTimeForLocation(newLocation)
            this.serviceList()
        },
        'setup.time': function () {
            this.serviceList()
        },
        setup: {
            handler(newVal, oldVal) {
                let newCity = this.locations.filter((item) => {
                    return item.id == newVal.location
                })[0]
                let oldCity = this.locations.filter((item) => {
                    return item.id == newVal.location
                })[0]
                if (undefined != this.eventTypes[newVal]) {
                    if (newCity != oldCity) {
                        this.setup.eventType = newCity.konfiapp_default_type || null
                    }
                } else {
                    this.setup.eventType = null
                }
            },
        },
    },
    methods: {
        /**
         * Ermittelt die Standard-Uhrzeit eines Ortes.
         *
         * @param {number | null} [locationId] Orts-ID, sonst die aktuell gewählte.
         * @returns {string} Uhrzeit im Format HH:mm.
         */
        defaultTimeForLocation(locationId) {
            const id = locationId === undefined ? this.setup.location : locationId
            const location = this.locations.find((item) => item.id == id)

            return location && location.default_time ? location.default_time.substr(0, 5) : ''
        },
        /**
         * Übernimmt den gewählten Zeitraum und berechnet die Gottesdienste neu.
         *
         * @param {Array<import('dayjs').Dayjs | null> | null} val Gewählter Zeitraum.
         * @returns {void}
         */
        onDateRangeChange(val) {
            if (val && val.length === 2 && val[1]) {
                this.setup.from = moment(val[0]).toISOString()
                this.setup.to = moment(val[1]).toISOString()
                this.serviceList()
            }
        },
        serviceList() {
            if (!this.setup.from) return
            if (!this.setup.to) return
            if (!this.setup.rhythm) return
            if (isNaN(this.setup.weekDay)) return
            if (this.setup.weekDay < 0) return
            if (this.setup.weekDay > 6) return

            this.computing = true
            this.services = []
            // find first instance
            let current = moment(this.startDate)
            while (Number(current.format('d')) != Number(this.setup.weekDay)) {
                current = current.add(1, 'day')
            }

            while (current <= this.endDate) {
                this.services.push({
                    date: moment(current),
                    time: this.setup.time || '',
                    locationText: this.location.name,
                    location: this.location.id,
                })
                current = current.add(7 * this.setup.rhythm, 'days')
            }
            this.computing = false
            this.computeCounter++
            this.$forceUpdate()
            this.$nextTick(() => {
                const ds = /** @type {{ setActive: (page: number) => void } | undefined} */ (
                    /** @type {unknown} */ (this.$refs.ds)
                )
                if (ds) ds.setActive(1)
            })
        },
        createServices() {
            const payload = {
                services: this.services,
                title: this.setup.title,
                eventType: this.setup.eventType,
            }
            this.$inertia.post(
                route('inputs.save', { input: 'multipleServices' }),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (payload)
                ),
            )
        },
        /**
         * Entfernt einen berechneten Gottesdienst aus der Tabelle.
         *
         * @param {number} index Index des Gottesdienstes.
         * @returns {void}
         */
        deleteRow(index) {
            this.services.splice(index, 1)
        },
    },
}
</script>

<style scoped></style>
