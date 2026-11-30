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
    <tbody>
        <tr
            v-for="city in cities"
            :key="city.id"
        >
            <td class="no-print">
                {{ city.name }}
            </td>
            <td
                v-for="day in dayItems"
                :key="day.id"
            >
                <CalendarDayEventsByCity
                    :day="day"
                    :city="city"
                />
            </td>
        </tr>
    </tbody>
</template>

<script>
import CalendarDayEventsByCity from './CalendarDayEventsByCity.vue'
import { typedApi } from './LiturgyEditor/Types/ApiClient.js'

/** @typedef {import('./Calendar/calendarTypes').CalendarCity} CalendarCity */
/** @typedef {{ id: import('./Calendar/calendarTypes').CalendarId, [key: string]: unknown }} CalendarDayRef */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'CalendarCitiesColumn',
    components: { CalendarDayEventsByCity },
    props: {
        days: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        return {
            cities: /** @type {CalendarCity[]} */ ([]),
        }
    },

    computed: {
        /**
         * Liefert die Kalendertage mit ihrer dokumentierten Kennung.
         *
         * @returns {CalendarDayRef[]} Kalendertage der aktuellen Ansicht.
         */
        dayItems() {
            return /** @type {CalendarDayRef[]} */ (/** @type {unknown} */ (this.days))
        },
    },

    created() {
        this.getData()
    },

    methods: {
        /**
         * Lädt die im Kalender darzustellenden Gemeinden.
         *
         * @param {string} [api_url] Alternative API-URL.
         * @returns {void}
         */
        getData(api_url) {
            const url = api_url || '/api/cities'
            typedApi(this.$api)()
                .get(url)
                .then((response) => {
                    this.cities = response.data
                })
        },
    },
}
</script>

<style scoped></style>
