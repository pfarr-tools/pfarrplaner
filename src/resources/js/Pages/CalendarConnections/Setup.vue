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
    <admin-layout title="Kalenderverbindung einrichten">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                @click="saveConnection"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" /><span
                    class="d-none d-md-inline"
                    >Speichern</span
                >
            </button>
            <button
                v-if="myConnection.id"
                class="btn btn-danger ms-1"
                @click="deleteConnection"
            >
                <span class="d-inline d-md-none mdi mdi-delete" /><span class="d-none d-md-inline"
                    >Löschen</span
                >
            </button>
        </template>
        <FormInput
            :model-value="myConnection.title ?? null"
            name="title"
            label="Bezeichnung der Verbindung"
            autofocus
            @update:model-value="myConnection.title = $event"
        />
        <fieldset>
            <legend>Inhalte</legend>
        </fieldset>
        <div
            v-for="(city, key) in cityList"
            :key="key"
            class="row"
        >
            <div class="col-md-4 text-bold">
                {{ city.name }}
            </div>
            <div class="col-md-8">
                <FormSelectize
                    v-model="syncEntry(city.id).connection_type"
                    :options="myContentOptions"
                />
            </div>
        </div>
        <FormSelectize
            v-model="myConnection.include_vacations"
            name="include_vacations"
            label="Urlaub eintragen"
            :options="myVacationOptions"
        />
        <FormCheck
            v-model="myConnection.include_hidden"
            name="include_hidden"
            label="Versteckte Gottesdienste mit einbeziehen"
        />
        <FormCheck
            v-model="myConnection.include_alternate"
            name="include_hidden"
            label="Vorbereitungstermine mit einbeziehen"
            help="z.B. Taufgespräche, Trauergespräche, Traugespräche"
        />
        <FormCheck
            v-model="myConnection.include_rite_anniversaries"
            name="include_rite_anniversaries"
            label="Erinnerung an den Jahrestag von Beerdigungen, Trauungen"
        />
    </admin-layout>
</template>

<script>
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'

/** @typedef {{ id: number | string, name?: string, pivot?: { connection_type: number } }} CityConnectionItem */
/** @typedef {Record<string, { connection_type: number }>} CitySyncMap */
/** @typedef {{ id?: number | string, title?: string, cities?: unknown, include_vacations?: string | number | null, include_hidden?: boolean, include_alternate?: boolean, include_rite_anniversaries?: boolean, [key: string]: unknown }} CalendarConnectionRecord */

export default {
    name: 'Setup',
    components: { FormCheck, FormSelectize, FormInput },
    props: {
        calendarConnection: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        // get cities / pivot data
        /** @type {CitySyncMap} */
        const myCitiesSync = {}
        const cityList = /** @type {CityConnectionItem[]} */ (/** @type {unknown} */ (this.cities))
        const myConnection = /** @type {CalendarConnectionRecord} */ (
            /** @type {unknown} */ (this.calendarConnection)
        )
        cityList.forEach((city) => {
            myCitiesSync[city.id] = { connection_type: 0 }
        })
        const connectedCities = /** @type {CityConnectionItem[]} */ (
            /** @type {unknown} */ (myConnection['cities'] ?? [])
        )
        connectedCities.forEach((city) => {
            myCitiesSync[city.id] = {
                connection_type: city.pivot ? city.pivot.connection_type : 0,
            }
        })

        return {
            myConnection,
            myContentOptions: [
                { id: 0, name: 'keine Einträge' },
                { id: 1, name: 'nur eigene Gottesdienste' },
                { id: 2, name: 'alle Gottesdienste' },
            ],
            myVacationOptions: [
                { id: 0, name: 'keinen Urlaub eintragen' },
                { id: 1, name: 'nur eigenen Urlaub + Vertretungen' },
            ],
            myCitiesSync: myCitiesSync,
        }
    },
    computed: {
        /**
         * Stellt die Kirchengemeinden in einer konkret typisierten Form bereit.
         *
         * @returns {CityConnectionItem[]} Kirchengemeinden der Verbindung.
         */
        cityList() {
            return /** @type {CityConnectionItem[]} */ (/** @type {unknown} */ (this.cities))
        },
    },
    methods: {
        /**
         * Liefert den Synchronisierungseintrag einer Kirchengemeinde und legt ihn bei Bedarf an.
         *
         * @param {number | string} cityId Kennung der Kirchengemeinde.
         * @returns {{ connection_type: number }} Synchronisierungseintrag.
         */
        syncEntry(cityId) {
            let entry = this.myCitiesSync[cityId]
            if (!entry) {
                entry = { connection_type: 0 }
                this.myCitiesSync[cityId] = entry
            }
            return entry
        },
        saveConnection() {
            this.myConnection.cities = this.myCitiesSync
            const data =
                /** @type {Record<string, import('@inertiajs/core').FormDataConvertible>} */ (
                    /** @type {unknown} */ (this.myConnection)
                )
            if (this.myConnection.id) {
                this.$inertia.patch(
                    route('calendarConnection.update', [this.myConnection.id]),
                    data,
                )
            } else {
                this.$inertia.post(route('calendarConnection.store'), data)
            }
        },
        deleteConnection() {
            if (!confirm('Willst du diese Verbindung wirklich löschen?')) return
            this.$inertia.delete(route('calendarConnection.destroy', [this.myConnection.id]))
        },
    },
}
</script>

<style scoped></style>
