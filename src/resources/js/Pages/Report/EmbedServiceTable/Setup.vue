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
    <admin-layout title="HTML-Code für eine Liste von Gottesdiensten erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="HTML-Code für eine Liste von Gottesdiensten erstellen"
                @click="renderReport"
            />
        </template>
        <FormSelectize
            v-model="myForm.listType"
            name="listType"
            label="Art der Liste"
            :options="myTables"
        />
        <div :key="myForm.listType">
            <FormSelectize
                v-if="myForm.listType != 'table-locations'"
                v-model="myForm.cities"
                name="cities[]"
                label="Liste für folgende Kirchengemeinden erstellen"
                :options="cities"
                multiple
            />
            <FormSelectize
                v-if="myForm.listType == 'table-locations'"
                v-model="myForm.locations"
                name="locations[]"
                label="Liste für folgende Orte erstellen"
                :options="locations"
                multiple
            />
            <FormInput
                v-if="myForm.listType == 'table-baptismalservices'"
                v-model="myForm.maxBaptisms"
                name="maxBaptisms"
                label="Maximale Anzahl von Taufen pro Gottesdienst"
                type="number"
            />
        </div>
        <FormInput
            v-model="myForm.limit"
            name="limit"
            label="Maximale Anzahl der anzuzeigenden Gottesdienste"
            type="number"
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

export default {
    name: 'Setup',
    components: {
        FormInput,
        FormSelectize,
        SaveButton,
    },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        /** @type {Array<{ id: number | string }>} */
        const cities = /** @type {Array<{ id: number | string }>} */ (this.cities)
        /** @type {Array<{ id: number | string }>} */
        const locations = /** @type {Array<{ id: number | string }>} */ (this.locations)

        return {
            myForm: {
                cities: cities.length ? [cities[0]?.id ?? null] : [],
                locations: locations.length ? [locations[0]?.id ?? null] : [],
                maxBaptisms: 3,
                limit: 5,
                listType: 'table-cities',
                'cors-origin': null,
            },
            myTables: [
                {
                    id: 'table-cities',
                    name: 'Gottesdienste in einer oder mehreren Kirchengemeinden',
                },
                { id: 'table-locations', name: 'Gottesdienste in einer oder mehreren Kirchen' },
                {
                    id: 'table-baptismalservices',
                    name: 'Taufgottesdienste in einer oder mehreren Kirchengemeinden',
                },
                { id: 'table-cc', name: 'Kinderkirche in einer oder mehreren Kirchengemeinden' },
            ],
        }
    },
    methods: {
        renderReport() {
            this.$inertia.post(
                route('reports.render', { report: 'embedServiceTable' }),
                this.myForm,
            )
        },
    },
}
</script>

<style scoped></style>
