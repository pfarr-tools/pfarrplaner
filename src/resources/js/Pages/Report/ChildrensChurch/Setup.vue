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
    <admin-layout title="Programm für die Kinderkirche erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Programm für die Kinderkirche erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'childrensChurch' })"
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
                v-model:from="from"
                v-model:to="to"
                label="Gottesdienste von"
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
import { submitReportForm } from '../../../helpers/submitReportForm'

/**
 * Kirchengemeinde in der Auswahlliste.
 *
 * @typedef {Object} CityOption
 * @property {number|string} id Kennung der Kirchengemeinde.
 */

export default {
    name: 'Setup',
    components: { FormDateRangePicker, FormCsrfToken, FormSelectize, SaveButton },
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
        /** @type {CityOption[]} */
        const cities = /** @type {CityOption[]} */ (/** @type {unknown} */ (this.cities))
        return {
            myCity: cities.length ? /** @type {CityOption} */ (cities[0]).id : null,
            from: moment().date(1).add(1, 'month'),
            to: moment().date(1).add(4, 'months'),
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'childrensChurch' }), {
                city: this.myCity,
                start: this.from,
                end: this.to,
            })
        },
    },
}
</script>

<style scoped></style>
