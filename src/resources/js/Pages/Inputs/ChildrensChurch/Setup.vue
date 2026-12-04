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
    <admin-layout title="Plan für die Kinderkirche bearbeiten">
        <template #navbar-left>
            <NavButton
                type="primary"
                title="Plan für die Kinderkirche anzeigen"
                icon="mdi mdi-table"
                @click="showTable"
            >
                Eingabe anzeigen
            </NavButton>
        </template>
        <FormSelectize
            v-model="setup.cities"
            label="Planungstabelle für folgende Kirchengemeinden erstellen"
            :options="cities"
            name="cities"
            multiple
        />
        <FormSelectize
            v-model="setup.locations"
            label="Auf folgende Orte beschränken"
            placeholder="Leer lassen für alle Orte"
            :options="locations"
            multiple
        />
        <DateRangeInput
            label="Zeitraum"
            :model-value="dateRange"
            @update:model-value="onDateRangeChange"
        />
    </admin-layout>
</template>

<script>
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import DateRangeInput from '../../../components/Ui/elements/DateRangeInput.vue'
export default {
    name: 'Setup',
    components: { DateRangeInput, NavButton, FormSelectize },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const firstCity = /** @type {{ id: number | string } | undefined} */ (this.cities[0])
        return {
            setup: {
                from: moment().format('DD.MM.YYYY'),
                to: moment().add(1, 'months').format('DD.MM.YYYY'),
                cities: firstCity ? [firstCity.id] : null,
                locations: [],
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
            this.$inertia.post(route('inputs.input', { input: 'childrensChurch' }), this.setup)
        },
    },
}
</script>

<style scoped></style>
