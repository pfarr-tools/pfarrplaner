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
    <admin-layout title="Übersicht der eingenommenen Opfer erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Übersicht der eingenommenen Opfer erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'offeringAmounts' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <CityLocationFilter
                v-model:city-model-value="myCities"
                v-model:location-model-value="myLocations"
                :cities="cities"
                :locations="locations"
                city-label="Bericht für folgende Kirchengemeinden erstellen"
                location-label="Auf folgende Orte beschränken"
                location-placeholder="Leer lassen für alle Orte"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Gottesdienste von"
                iso-date
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import CityLocationFilter from '../../../components/Reports/CityLocationFilter.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
export default {
    name: 'Setup',
    components: { CityLocationFilter, FormDateRangePicker, FormCsrfToken, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
        locations: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const myStart = moment().startOf('year')
        const myEnd = moment().endOf('year')

        return {
            myCities: this.cities.length ? [this.cities[0].id] : null,
            myLocations: [],
            myStart,
            myEnd,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'offeringAmounts' }), {
                cities: this.myCities,
                locations: this.myLocations,
                start: this.myStart,
                end: this.myEnd,
            })
        },
    },
}
</script>

<style scoped></style>
