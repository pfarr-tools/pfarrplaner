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
    <div class="calendar-month calendar-horizontal">
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th class="no-print text-start" />
                    <CalendarDayHeader
                        v-for="(day, index) in myDays"
                        :key="'_day_' + index"
                        :day="day"
                        :index="index"
                    />
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="city in cities"
                    :key="city.id"
                >
                    <th class="city-title">
                        <span class="pt-2">{{ city.name }}</span
                        ><span class="mdi mdi-arrow-down-circle pt-2" />
                    </th>
                    <CalendarCell
                        v-for="(day, index) in myDays"
                        :key="city.loading + '_' + day.date + '_' + city.id"
                        :day="day"
                        :target-mode="targetMode"
                        :target="cellTarget"
                        :index="index"
                        :services="getServices(city, day)"
                        :city="city"
                        :can-create="canCreate"
                    />
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
import CalendarDayHeader from '../Day/Header.vue'
import CalendarCell from '../Cell.vue'
export default {
    name: 'CalendarNavHorizontal',
    components: { CalendarCell, CalendarDayHeader },
    props: {
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        days: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarDayData[]>} */
            type: Array,
            /** Standardmäßig werden keine Tage dargestellt. */
            default: () => [],
        },
        cities: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarCity[]>} */
            type: Array,
            /** Ohne übergebene Gemeinden bleibt die Auswahl leer. */
            default: () => [],
        },
        services: {
            /** @type {import('vue').PropType<Record<import('../calendarTypes').CalendarId, Record<string, import('../calendarTypes').CalendarService[]>>>} */
            type: Object,
            /** Ohne übergebene Gottesdienste bleibt die Kalenderansicht leer. */
            default: () => ({}),
        },
        years: {
            /** @type {import('vue').PropType<number[]>} */
            type: Array,
            /** Standardmäßig stehen keine Jahre zur Auswahl. */
            default: () => [],
        },
        canCreate: Boolean,
        collapseState: {
            type: Object,
            /** Standardmäßig sind keine Tagesbereiche eingeklappt. */
            default: () => ({}),
        },
        targetMode: Boolean,
        target: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarTarget>} */
            type: Object,
            default: null,
        },
    },
    data() {
        const myDays = this.days

        for (const dayId in myDays) {
            const day = myDays[dayId]
            if (day) day['index'] = dayId
        }
        return {
            myDays: myDays,
        }
    },
    computed: {
        serviceCount() {
            return Object.keys(this.services).length
        },
        /**
         * Stellt das Zuordnungsziel für die Kalenderzelle bereit.
         *
         * @returns {Record<string, unknown>} Zuordnungsziel der Zelle.
         */
        cellTarget() {
            return /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (this.target))
        },
    },
    methods: {
        /**
         * Formatiert einen Monat als Titel.
         *
         * @param {string | Date} d Datum des Monats.
         * @returns {string} Formatierter Titel.
         */
        title: function (d) {
            return moment(d).locale('de').format('MMMM YYYY')
        },
        /**
         * Gibt die Gottesdienste einer Gemeinde an einem Tag zurück.
         *
         * @param {import('../calendarTypes').CalendarCity} city Gemeinde.
         * @param {import('../calendarTypes').CalendarDayData} day Tag.
         * @returns {import('../calendarTypes').CalendarService[]} Gottesdienste des Tages.
         */
        getServices(city, day) {
            const dayId = day.id ?? day.date
            const cityServices = this.services[city.id]
            if (!cityServices) return []
            return cityServices[dayId] ?? []
        },
    },
}
</script>

<style scoped>
table.table thead th {
    vertical-align: top;
}

.city-title {
    writing-mode: sideways-lr;
    padding: 1px;
}

.btn-xs.mt-3 {
    padding: 1em 0.75em;
}
</style>
