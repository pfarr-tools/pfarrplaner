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
    <admin-layout title="Terminliste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Terminliste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'eventList' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCity"
                name="city"
                label="Liste für folgende Kirchengemeinde erstellen"
                :options="cities"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Von"
                iso-date
            />
            <FormCheck
                v-model="mixOutlook"
                name="mixOutlook"
                label="Veranstaltungen aus dem Outlook-Kalender mit aufnehmen."
            />
            <FormCheck
                v-model="mixOP"
                name="mixOP"
                label="Veranstaltungen aus dem Online Planer mit aufnehmen."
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

/** @typedef {{ id: string | number, name?: string, [key: string]: unknown }} CityOption */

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
            required: true,
        },
    },
    data() {
        const myStart = moment().startOf('month').add(1, 'month')
        const myEnd = moment().startOf('month').add(2, 'months').subtract(1, 'day')
        const cities = /** @type {CityOption[]} */ (/** @type {unknown} */ (this.cities))

        return {
            myCity: cities[0]?.id ?? null,
            myStart,
            myEnd,
            mixOutlook: false,
            mixOP: false,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'eventList' }), {
                city: this.myCity,
                start: this.myStart,
                end: this.myEnd,
                mixOutlook: this.mixOutlook,
                mixOP: this.mixOP,
            })
        },
    },
}
</script>

<style scoped></style>
