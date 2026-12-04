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
    <admin-layout title="Adressliste der Angehörigen erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Adressliste der Angehörigen erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'funeralsRelatives' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCity"
                name="city"
                label="Adressliste für Beerdigungen in folgender Kirchengemeinde erstellen:"
                :options="cities"
            />
            <input
                v-model="myCity"
                type="hidden"
                name="city"
            />
            <FormDatePicker
                v-model="myStart"
                name="start"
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
import FormDatePicker from '../../../components/Ui/forms/FormDatePicker.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
export default {
    name: 'Setup',
    components: { FormDatePicker, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        start: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
    },
    data() {
        const firstCity = /** @type {{ id: number | string } | undefined} */ (this.cities[0])
        return {
            myCity: firstCity ? firstCity.id : null,
            myStart: this.start,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'funeralsRelatives' }), {
                city: this.myCity,
                start: this.myStart,
            })
        },
    },
}
</script>

<style scoped></style>
