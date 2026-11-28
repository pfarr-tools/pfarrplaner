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
    <admin-layout title="Planungstabelle">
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
                Änderungen werden gespeichert ... <span class="mdi mdi-spin mdi-loading"></span>
            </div>
            <div
                v-if="saved"
                class="alert alert-success"
            >
                <span class="mdi mdi-check"></span> Änderungen wurden automatisch gespeichert.
            </div>
        </template>
        <div v-if="serviceSlugs.length - serviceLoaded == 0">
            <dataset
                v-slot="{ ds }"
                :ds-data="services"
                ds-sort-by="date"
            >
                <div class="row">
                    <div class="col-md-12">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover d-md-table">
                                <thead>
                                    <tr>
                                        <th>Gottesdienst</th>
                                        <th
                                            v-for="(
                                                ministry, ministryKey, ministryIndex
                                            ) in ministries"
                                        >
                                            {{ ministry }}
                                        </th>
                                    </tr>
                                </thead>
                                <dataset-item tag="tbody">
                                    <template #default="{ row, rowIndex }">
                                        <tr>
                                            <td>
                                                {{ row.date }}, {{ row.timeText }}<br />
                                                {{ row.locationText }}
                                                <div>
                                                    <span class="badge bg-secondary">{{
                                                        row.city.name
                                                    }}</span>
                                                </div>
                                                <div>
                                                    <nav-button
                                                        type="primary"
                                                        icon="mdi mdi-pencil"
                                                        force-icon
                                                        class="btn-sm"
                                                        force-no-text
                                                        title="Gottesdienst bearbeiten (in neuem Tab)"
                                                        @click="editService(row)"
                                                        >Bearbeiten
                                                    </nav-button>
                                                </div>
                                            </td>
                                            <td
                                                v-for="(
                                                    ministry, ministryKey, ministryIndex
                                                ) in ministries"
                                                :key="ministryKey + rowIndex"
                                            >
                                                <people-select
                                                    :label="ministry"
                                                    :people="users"
                                                    :teams="teams"
                                                    :include-teams-from-city="row.city"
                                                    :city="row.city"
                                                    v-model="row.ministries[ministryKey]"
                                                    :key="
                                                        'people_' +
                                                        rowIndex +
                                                        '_' +
                                                        ministryKey +
                                                        '_' +
                                                        users.length
                                                    "
                                                    @added="onPersonAdded"
                                                    @update:modelValue="
                                                        onMinistryChanged(row, ministryKey, $event)
                                                    "
                                                />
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
import axios from 'axios'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import __ from 'lodash'

export default {
    name: 'PlanningInputForm',
    components: {
        NavButton,
        PeopleSelect,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    props: {
        serviceSlugs: {
            /** @type {import('vue').PropType<string[]>} */
            type: Array,
            required: true,
        },
        users: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        ministries: {
            /** @type {import('vue').PropType<Record<string, string>>} */
            type: Object,
            required: true,
        },
        teams: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
    },
    created() {
        var myMinistries = []
        Object.keys(this.ministries).forEach((ministry) => {
            if (!['P', 'O', 'M', 'A'].includes(ministry)) myMinistries.push(ministry)
        })
        this.serviceSlugs.forEach((slug) => {
            if (slug) {
                axios.get(route('service.data', { service: slug })).then((response) => {
                    var record = {
                        ministries:
                            /** @type {Record<string, Array<{ id: number | string }>>} */ ({}),
                        slug: response.data.slug,
                        date: moment(response.data.date).format('DD.MM.YYYY'),
                        rawDate: moment(response.data.date).format('YYYYMMDD'),
                        day: response.data.day,
                        locationText: response.data.locationText,
                        timeText: response.data.timeText,
                        city: response.data.city,
                    }
                    for (const ministryKey in this.ministries) {
                        if (!['P', 'O', 'M', 'A'].includes(ministryKey)) {
                            record['ministries'][ministryKey] =
                                response.data.ministriesByCategory[ministryKey] || []
                        } else {
                            const ministryKeys = /** @type {Record<string, string>} */ (
                                this.basicMinistryKeys
                            )
                            record['ministries'][ministryKey] =
                                response.data[ministryKeys[ministryKey]] || []
                        }
                    }

                    this.services.push(record)
                    this.services = __.orderBy(this.services, ['rawDate'], ['asc'])
                    this.serviceLoaded++
                })
            } else {
                this.serviceLoaded++
            }
        })
    },
    data() {
        let columnWidth = 4
        let ministryCount = Object.keys(this.ministries).length
        if (ministryCount == 1) columnWidth = 12
        if (ministryCount == 2) columnWidth = 6

        return {
            basicMinistryKeys: {
                P: 'pastors',
                O: 'organists',
                M: 'sacristans',
                A: 'otherParticipants',
            },
            serviceLoaded: 0,
            services: /** @type {import('../Types/PageTypes').PlanningService[]} */ ([]),
            columnWidth: columnWidth,
            saving: false,
            saved: false,
            showEntries: 25,
            addPerson: /** @type {Record<string, unknown> | null} */ (null),
            saveHandlers: /** @type {Record<string, () => void>} */ ({}),
            saveQueue:
                /** @type {Record<string, import('../Types/PageTypes').PlanningServiceSnapshot>} */ ({}),
            saveInFlight: /** @type {Record<string, boolean>} */ ({}),
        }
    },
    methods: {
        /**
         * Erzeugt eine kompakte Kopie der Personen-Zuordnung eines Gottesdienstes.
         *
         * @param {import('../Types/PageTypes').PlanningService} service Gottesdienst.
         * @returns {import('../Types/PageTypes').PlanningServiceSnapshot} Kompakte Kopie.
         */
        cloneService(service) {
            return {
                slug: service.slug,
                ministries: Object.fromEntries(
                    Object.entries(service.ministries || {}).map(([ministryKey, people]) => [
                        ministryKey,
                        (people || []).map((person) =>
                            person && person.id ? { id: person.id } : person,
                        ),
                    ]),
                ),
            }
        },
        /**
         * Übernimmt eine geänderte Personen-Zuordnung und veranlasst das Speichern.
         *
         * @param {import('../Types/PageTypes').PlanningService} service Gottesdienst.
         * @param {string} ministryKey Dienst-Schlüssel.
         * @param {Array<{ id: number | string }>} people Zugeordnete Personen.
         * @returns {void}
         */
        onMinistryChanged(service, ministryKey, people) {
            service.ministries[ministryKey] = people
            this.saveService(service.slug, service)
        },
        /**
         * Liefert den entprellten Speicherhandler für einen Gottesdienst.
         *
         * @param {string} slug Slug des Gottesdienstes.
         * @returns {() => void} Entprellter Speicherhandler.
         */
        getSaveHandler(slug) {
            if (!this.saveHandlers[slug]) {
                this.saveHandlers[slug] = __.debounce(() => {
                    this.flushQueuedSave(slug)
                }, 400)
            }

            return this.saveHandlers[slug]
        },
        /**
         * Stellt einen Gottesdienst zum entprellten Speichern in die Warteschlange.
         *
         * @param {string} slug Slug des Gottesdienstes.
         * @param {import('../Types/PageTypes').PlanningService} service Zu speichernder Gottesdienst.
         * @returns {void}
         */
        saveService(slug, service) {
            this.saved = false
            this.saving = true
            this.$forceUpdate()

            this.saveQueue[slug] = this.cloneService(service)
            this.getSaveHandler(slug)()
        },
        /**
         * Sendet den nächsten wartenden Gottesdienst an den Server.
         *
         * @param {string} slug Slug des Gottesdienstes.
         * @returns {void}
         */
        flushQueuedSave(slug) {
            if (this.saveInFlight[slug] || !this.saveQueue[slug]) return

            const payload = this.saveQueue[slug]
            delete this.saveQueue[slug]
            this.saveInFlight[slug] = true

            const api = /** @type {import('../Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            api.post(route('inputs.save', { input: 'planning' }), payload)
                .then((response) => {
                    this.saving = false
                    this.saved = true
                    this.$forceUpdate()
                })
                .finally(() => {
                    this.saveInFlight[slug] = false

                    if (this.saveQueue[slug]) {
                        this.flushQueuedSave(slug)
                        return
                    }

                    this.addPerson = null
                })
        },
        /**
         * Öffnet den Gottesdienst im Editor.
         *
         * @param {import('../Types/PageTypes').PlanningService} service Zu bearbeitender Gottesdienst.
         * @returns {void}
         */
        editService(service) {
            window.open(route('service.edit', { service: service.slug }))
        },
        /**
         * Übernimmt eine neu hinzugefügte Person.
         *
         * @param {Record<string, unknown>} person Hinzugefügte Person.
         * @returns {void}
         */
        onPersonAdded(person) {
            this.addPerson = person
        },
    },
}
</script>

<style scoped>
.alert.alert-success {
    animation: fadeOut 5s forwards;
}
</style>
