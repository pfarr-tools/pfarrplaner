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
    <admin-layout title="GiroCodes für Gottesdienste erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="GiroCodes für Gottesdienste erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'giroCodeQR' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCity"
                name="city"
                label="GiroCodes für folgende Kirchengemeinde erstellen"
                :options="cities"
            />
            <input
                v-model="myCity"
                type="hidden"
                name="city"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Gottesdienste von"
                iso-date
            />
            <FormInput
                v-model="myCopies"
                name="copies"
                label="Anzahl Kopien pro QR-Code"
                type="number"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/**
 * Kirchengemeinde mit ihrer Kennung für die GiroCode-Auswahl.
 *
 * @typedef {{ id: number | string, name?: string, [key: string]: unknown }} GiroCodeCity
 */

export default {
    name: 'Setup',
    components: { FormDateRangePicker, FormInput, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        start: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
    },
    data() {
        const myStart = moment()
        const myEnd = moment().add(3, 'months')
        const myCopies = 1

        return {
            myCity: this.cities.length
                ? /** @type {GiroCodeCity} */ (/** @type {unknown} */ (this.cities[0])).id
                : null,
            myStart,
            myEnd,
            myCopies,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'giroCodeQR' }), {
                city: this.myCity,
                start: this.myStart,
                end: this.myEnd,
                copies: this.myCopies,
            })
        },
    },
}
</script>

<style scoped></style>
