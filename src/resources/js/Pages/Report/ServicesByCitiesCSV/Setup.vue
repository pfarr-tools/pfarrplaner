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
    <admin-layout title="Liste der Gottesdienste für bestimmte Kirchengemeinden erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Liste der Gottesdienste für bestimmte Kirchengemeinden erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'servicesByCitiesCSV' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCities"
                name="cities[]"
                label="Kirchengemeinden"
                :options="cities"
                multiple
            />
            <FormCheck
                v-model="myFullLocation"
                name="full_location"
                label="Komplette Ortsangabe bei der Bezeichung des Gottesdienstortes"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Von"
                iso-date
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {{ id: string | number, [key: string]: unknown }} CityRecord */

export default {
    name: 'Setup',
    components: {
        FormCheck,
        FormDateRangePicker,
        FormCsrfToken,
        FormSelectize,
        SaveButton,
    },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const myStart = moment().startOf('month').add(1, 'month')
        const myEnd = moment().endOf('year')
        const cities = /** @type {CityRecord[]} */ (/** @type {unknown} */ (this.cities))
        const firstCityId = cities[0]?.id

        return {
            myStart,
            myEnd,
            myCities: firstCityId === undefined ? [] : [firstCityId],
            myFullLocation: true,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'servicesByCitiesCSV' }), {
                cities: this.myCities,
                full_location: this.myFullLocation,
                start: this.myStart,
                end: this.myEnd,
            })
        },
    },
}
</script>

<style scoped></style>
