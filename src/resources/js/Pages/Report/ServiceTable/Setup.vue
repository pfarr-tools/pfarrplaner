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
    <admin-layout title="Jahresplan der Gottesdienste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Jahresplan der Gottesdienste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'serviceTable' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Jahresplan für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormInput
                v-model="myYear"
                name="year"
                label="Jahr"
                type="number"
            />
            <FormSelectize
                v-model="myMinistries"
                name="ministries[]"
                label="Folgende Dienste mit einschließen"
                :options="ministries"
                multiple
            />
            <FormSelectize
                v-model="myNameFormat"
                name="name_format"
                label="Namen ausgeben als"
                :options="nameFormats"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {{ id: string | number, name?: string, [key: string]: unknown }} CityRecord */
/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */

export default {
    name: 'Setup',
    components: { CityLocationFilter, FormInput, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        ministries: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const nameFormats = [
            { id: 1, name: 'Pfr. Müller' },
            { id: 2, name: 'Pfr. K. Müller' },
            { id: 3, name: 'Pfr. Karl Müller' },
        ]

        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const cities = /** @type {CityRecord[]} */ (/** @type {unknown} */ (this.cities))

        return {
            myUser: pageProps.currentUser.data.id,
            myMinistries: [],
            myCities: cities[0] ? [cities[0].id] : [],
            myLocations: [],
            myYear: moment().format('YYYY'),
            nameFormats,
            myNameFormat: 3,
        }
    },
    computed: {
        /**
         * Gibt die Gemeinden als Kennungen an den Filter weiter.
         *
         * @returns {FilterValue[]} Gemeindekennungen.
         */
        filterCities() {
            return /** @type {FilterValue[]} */ (/** @type {unknown} */ (this.cities))
        },
        /**
         * Gibt die Orte als Filterdatensätze an den Filter weiter.
         *
         * @returns {FilterLocation[]} Ortsdatensätze.
         */
        filterLocations() {
            return /** @type {FilterLocation[]} */ (/** @type {unknown} */ (this.locations))
        },
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'serviceTable' }), {
                cities: this.myCities,
                locations: this.myLocations,
                year: this.myYear,
                ministries: this.myMinistries,
                name_format: this.myNameFormat,
            })
        },
    },
}
</script>

<style scoped></style>
