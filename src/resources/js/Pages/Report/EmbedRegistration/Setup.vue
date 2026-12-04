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
    <admin-layout title="HTML-Code für eine Veranstaltungstabelle erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="HTML-Code für eine Veranstaltungstabelle erstellen"
                @click="renderReport"
            />
        </template>
        <FormSelectize
            v-model="myForm.includeCities"
            name="includeCities[]"
            label="Folgende Kirchengemeinden mit einbeziehen"
            :options="cities"
            multiple
        />
        <FormDatePicker
            v-model="myForm.singleDay"
            name="singleDay"
            label="Begrenzen auf einen Tag?"
            placeholder="Leer lassen, um alle Tage anzuzeigen"
            iso-date
        />
        <FormInput
            v-model="myForm.singleService"
            name="singleService"
            label="Nur einen bestimmten Gottesdienst anzeigen?"
            placeholder="ID des Gottesdienstes; leer lassen, um alle Gottesdienste zu zeigen"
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
import FormDatePicker from '../../../components/Ui/forms/FormDatePicker.vue'

export default {
    name: 'Setup',
    components: { FormDatePicker, FormInput, FormSelectize, SaveButton },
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
        const cities = /** @type {Array<{ id: string | number, [key: string]: unknown }>} */ (
            /** @type {unknown} */ (this.cities)
        )

        return {
            myForm: {
                includeCities: cities.length && cities[0] ? [cities[0].id] : null,
                singleDay: null,
                singleService: null,
                'cors-origin': null,
            },
        }
    },
    methods: {
        renderReport() {
            this.$inertia.post(
                route('reports.render', { report: 'embedRegistration' }),
                this.myForm,
            )
        },
    },
}
</script>

<style scoped></style>
