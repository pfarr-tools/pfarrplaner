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
    <admin-layout title="Bestattung hinzufügen">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                :disabled="!(funeral.city && funeral.location && funeral.date && funeral.name)"
                @click.prevent="createFuneral"
            >
                Erstellen
            </button>
        </template>
        <FormGroup label="Datum">
            <date-picker
                v-model="funeral.date"
                :config="myDatePickerConfig"
                iso-date
                @input="checkPools"
            />
        </FormGroup>
        <FormSelectize
            v-model="funeral.city"
            :options="cities"
            name="city"
            id-key="id"
            title-key="name"
            label="Kirchengemeinde"
        />
        <LocationSelect
            v-model="funeral.location"
            :locations="locations"
            name="location"
            label="Ort"
            @set-location="setLocation"
        />
        <FormInput
            v-model="funeral.name"
            label="Verstorbene:r"
            placeholder="Nachname, Vorname"
            name="name"
        />
        <FormGroup
            :key="pastorUpdated"
            :label="labels.pastor"
        >
            <PeopleSelect
                v-model="funeral.pastor"
                :people="people"
                :city="{ id: funeral.city }"
            />
        </FormGroup>
        <div v-if="mastered.length">
            <hr />
            <div
                v-for="masteredPool in mastered"
                :key="masteredPool.pool.name"
            >
                <h3><span class="mdi mdi-pool" /> Pool "{{ masteredPool.pool.name }}"</h3>
                <div class="text-sm text-muted">
                    (Du bist Poolmaster:in von
                    {{ moment(masteredPool.start).format('DD.MM.YYYY') }}
                    bis {{ moment(masteredPool.end).format('DD.MM.YYYY') }})
                </div>

                <FakeTable
                    v-if="Object.keys(poolUsers).length > 0"
                    :key="'pools_' + poolsUpdated"
                    :columns="[3, 4, 4, 1]"
                    :headers="['Name', 'Vorhandene Dienste', 'Abwesenheiten', '']"
                    collapsed-header="Anwesende Kolleg:innen"
                >
                    <div
                        v-for="(poolUser, userIndex) in masteredPool.pool.users"
                        :key="'pool_user_' + userIndex"
                    >
                        <div
                            v-if="!poolUsers[poolUser.id]?.absent"
                            class="row mb-3 p-1"
                            :class="{ 'stripe-odd': userIndex % 2 == 0 }"
                        >
                            <div class="col-md-3 font-bold">
                                {{ poolUser.name }}
                                <div
                                    v-if="poolUser.phone"
                                    class="text-sm"
                                >
                                    {{ poolUser.phone }}
                                </div>
                                <div
                                    v-if="poolUser.email"
                                    class="text-sm"
                                >
                                    <a :href="'mailto:' + poolUser.email">{{ poolUser.email }}</a>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div v-if="poolUsers[poolUser.id]?.services.length == 0">keine</div>
                                <ul
                                    v-else
                                    class="text-sm"
                                >
                                    <li
                                        v-for="service in poolUsers[poolUser.id]?.services"
                                        :key="
                                            service.date + service.titleText + service.locationText
                                        "
                                    >
                                        {{ moment(service.date).format('DD.MM.YYYY, HH:mm') }} Uhr,
                                        {{ service.locationText }}<br />
                                        <b>{{ service.titleText }}</b>
                                    </li>
                                </ul>
                            </div>
                            <div class="col-md-4">
                                <div v-if="poolUsers[poolUser.id]?.absences.length == 0">keine</div>
                                <ul
                                    v-else
                                    class="text-sm"
                                >
                                    <li
                                        v-for="absence in poolUsers[poolUser.id]?.absences"
                                        :key="absence.from + absence.to + absence.reason"
                                    >
                                        {{ moment(absence.from).format('DD.MM.YYYY') }}-{{
                                            moment(absence.to).format('DD.MM.YYYY')
                                        }}<br />
                                        <b>{{ absence.reason }}</b>
                                    </li>
                                </ul>
                            </div>
                            <div class="col-md-1">
                                <button
                                    class="btn btn-primary me-2"
                                    @click="setPastor(poolUser)"
                                >
                                    Übernehmen
                                </button>
                            </div>
                        </div>
                    </div>
                </FakeTable>
            </div>
        </div>
    </admin-layout>
</template>

<script>
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import LocationSelect from '../../components/Ui/elements/LocationSelect.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
import FakeTable from '../../components/Ui/FakeTable.vue'

export default {
    name: 'FuneralWizard',
    components: { FakeTable, PeopleSelect, FormInput, LocationSelect, FormGroup, FormSelectize },
    props: {
        cities: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        locations: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        people: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        user: {
            /** @type {import('vue').PropType<{ id: number }>} */
            type: Object,
            required: true,
        },
        mastered: {
            /** @type {import('vue').PropType<import('./Types/RiteTypes').MasteredPool[]>} */
            type: Array,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            myDatePickerConfig: {
                format: 'DD.MM.YYYY HH:mm',
                locale: 'de',
            },
            funeral: {
                date: null,
                city: null,
                location: /** @type {number | null} */ (null),
                name: null,
                pastor: /** @type {Array<Record<string, unknown>>} */ ([
                    pageProps.currentUser.data,
                ]),
            },
            poolsUpdated: 0,
            pastorUpdated: 0,
            poolUsers: /** @type {import('./Types/RiteTypes').PoolUserInfo[]} */ ([]),
            myCities: this.cities,
            originalCities: [...this.cities],
        }
    },
    computed: {
        /**
         * Liefert die Beschriftungen aus den Inertia-Seiten-Props.
         *
         * @returns {import('../Inputs/Types/PageTypes').PageLabels} Beschriftungen.
         */
        labels() {
            const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return pageProps.labels
        },
    },
    methods: {
        /**
         * Übernimmt die ausgewählte Gemeinde.
         *
         * @param {number} e Orts-ID.
         * @returns {void}
         */
        setLocation(e) {
            this.funeral.location = e
        },
        /**
         * Legt die Beerdigung aus den Wizard-Angaben an.
         *
         * @returns {void}
         */
        createFuneral() {
            this.$inertia.post(
                route('funerals.wizard.save'),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.funeral)
                ),
            )
        },
        /**
         * Lädt die Poolinformationen für den gewählten Termin.
         *
         * @param {string} date Datum im ISO-Format.
         * @returns {void}
         */
        checkPools(date) {
            console.log('checkPools', date)
            const api = /** @type {import('../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            api.get(
                route('api.pools.mastered', {
                    user: this.user.id,
                    date: date.substring(0, 10),
                }),
            ).then((response) => {
                this.poolUsers = response.data.users
                this.poolsUpdated++
            })
        },
        /**
         * Übernimmt eine Person als Pfarrer:in.
         *
         * @param {Record<string, unknown>} user Ausgewählte Person.
         * @returns {void}
         */
        setPastor(user) {
            this.funeral.pastor = [user]
            this.pastorUpdated++
        },
    },
}
</script>

<style scoped>
.text-sm {
    font-size: 0.8em;
}
</style>
