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
    <admin-layout title="HTML-Code für Gottesdienststreams erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="HTML-Code für Gottesdienststreams erstellen"
                @click="renderReport"
            />
        </template>
        <FormSelectize
            v-model="myForm.city"
            name="city"
            label="Code für folgende Kirchengemeinde erstellen"
            :options="cities"
        />
        <FormInput
            v-model="myForm['cors-origin']"
            name="cors-origin"
            label="Aufrufende Website"
            placeholder="z.B. https://www.tailfingen-evangelisch.de"
        />
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'

/** @typedef {{ id: number | string, [key: string]: unknown }} CityOption */

export default {
    name: 'Setup',
    components: { FormInput, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const cities = /** @type {CityOption[]} */ (/** @type {unknown} */ (this.cities))
        const firstCity = cities[0]

        return {
            myForm: {
                city: firstCity ? firstCity.id : null,
                'cors-origin': null,
            },
        }
    },
    methods: {
        renderReport() {
            this.$inertia.post(route('reports.render', { report: 'embedStreaming' }), this.myForm)
        },
    },
}
</script>

<style scoped></style>
