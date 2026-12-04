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
    <admin-layout title="Themenplan der Gottesdienste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Themenplan der Gottesdienste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'serviceThemes' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="filterCities"
                :locations="filterLocations"
                city-label="Themenplan für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormInput
                v-model="myYear"
                name="year"
                label="Jahr"
                type="number"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {string | number} FilterValue */
/** @typedef {{ id?: FilterValue, city_id?: FilterValue, [key: string]: unknown }} FilterLocation */

export default {
    name: 'Setup',
    components: { CityLocationFilter, FormInput, FormCsrfToken, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const firstCity = /** @type {{ id: FilterValue } | undefined} */ (this.cities[0])

        return {
            myUser: pageProps.currentUser.data.id,
            myCities: firstCity ? [firstCity.id] : [],
            myLocations: [],
            myYear: moment().format('YYYY'),
        }
    },
    computed: {
        /**
         * Stellt die Städte in der vom Filter erwarteten Form bereit.
         *
         * @returns {FilterValue[]} Städte des Filters.
         */
        filterCities() {
            return /** @type {FilterValue[]} */ (this.cities)
        },
        /**
         * Stellt die Orte in der vom Filter erwarteten Form bereit.
         *
         * @returns {FilterLocation[]} Orte des Filters.
         */
        filterLocations() {
            return /** @type {FilterLocation[]} */ (this.locations)
        },
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'serviceThemes' }), {
                cities: this.myCities,
                locations: this.myLocations,
                year: this.myYear,
            })
        },
    },
}
</script>

<style scoped></style>
