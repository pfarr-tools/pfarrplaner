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
    <admin-layout title="Planungstabelle konfigurieren">
        <template #navbar-left>
            <nav-button
                type="primary"
                icon="mdi mdi-table"
                :disabled="setup.ministries.length == 0"
                :title="
                    setup.ministries.length
                        ? 'Planungstabelle erstellen und anzeigen'
                        : 'Du musst mindestens einen Dienst auswählen, um eine Planungstabelle erstellen zu können.'
                "
                @click="showTable"
                >Planungstabelle anzeigen</nav-button
            >
        </template>
        <form-selectize
            label="Planungstabelle für folgende Kirchengemeinden erstellen"
            :options="cities"
            v-model="setup.cities"
            name="cities"
            multiple
        />
        <form-selectize
            label="Auf folgende Orte beschränken"
            placeholder="Leer lassen für alle Orte"
            v-model="setup.locations"
            :options="locations"
            multiple
        />
        <date-range-input
            label="Zeitraum"
            :model-value="dateRange"
            @update:modelValue="onDateRangeChange"
        />
        <form-selectize
            name="ministries"
            label="Folgende Dienste anzeigen"
            :help="setup.ministries.length ? '' : 'Bitte wähle mindestens einen Dienst aus.'"
            :options="myMinistries"
            v-model="setup.ministries"
            multiple
        />
    </admin-layout>
</template>

<script>
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import DateRangeInput from '../../../components/Ui/elements/DateRangeInput.vue'
export default {
    name: 'PlanningInputSetup',
    components: { DateRangeInput, LocationSelect, NavButton, FormSelectize },
    props: ['cities', 'ministries', 'locations'],
    data() {
        var myMinistries = []
        for (const ministryKey in this.ministries) {
            myMinistries.push({ id: ministryKey, name: this.ministries[ministryKey] })
        }
        return {
            myMinistries: myMinistries,
            setup: {
                from: moment().format('DD.MM.YYYY'),
                to: moment().add(1, 'months').format('DD.MM.YYYY'),
                cities: this.cities.length ? [this.cities[0].id] : null,
                locations: [],
                ministries: ['P'],
            },
        }
    },
    computed: {
        dateRange() {
            return [
                this.setup.from ? moment(this.setup.from, 'DD.MM.YYYY') : null,
                this.setup.to ? moment(this.setup.to, 'DD.MM.YYYY') : null,
            ]
        },
    },
    methods: {
        /**
         * Übernimmt den gewählten Zeitraum in die Einstellungen.
         *
         * @param {Array<import('dayjs').Dayjs | null> | null} val Gewählter Zeitraum.
         * @returns {void}
         */
        onDateRangeChange(val) {
            if (val && val.length === 2 && val[1]) {
                this.setup.from = moment(val[0]).format('DD.MM.YYYY')
                this.setup.to = moment(val[1]).format('DD.MM.YYYY')
            }
        },
        showTable() {
            this.$inertia.post(route('inputs.input', { input: 'planning' }), this.setup)
        },
    },
}
</script>

<style scoped></style>
