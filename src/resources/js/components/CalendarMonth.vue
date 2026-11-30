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
    <main class="py-1">
        <div class="calendar-month">
            <h1 class="print-only">Bla</h1>
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th class="no-print">Kirchengemeinde</th>
                        <th
                            v-for="day in days"
                            :key="day.id"
                            :class="renderClassAttribute(day)"
                            :title="renderDayTitle(day)"
                            :data-day="day.id"
                        >
                            <RichText :html="formatDate(day.date)" />
                        </th>
                    </tr>
                </thead>
                <calendar-cities-column :days="days" />
            </table>
            <hr />
        </div>
    </main>
</template>

<script>
import RichText from '@/components/Ui/elements/RichText.vue'
import { typedApi } from './LiturgyEditor/Types/ApiClient.js'

/** @typedef {import('./Calendar/calendarTypes').CalendarDayData} CalendarDayData */

export default {
    name: 'CalendarMonth',
    components: { RichText },
    props: {
        year: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
        month: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
    },
    data() {
        return {
            days: /** @type {CalendarDayData[]} */ ([]),
        }
    },

    created() {
        this.getData()
    },
    beforeMount() {
        this.days.forEach((day) => {
            day['collapsed'] = day.day_type === 1
            day['foo'] = 'bar'
        })
    },

    methods: {
        /**
         * Lädt die Tagesdaten des gewählten Monats.
         *
         * @param {string} [api_url] Alternative API-URL.
         * @returns {void}
         */
        getData(api_url) {
            const url = api_url || '/api/calendar/month/' + this.year + '/' + this.month
            typedApi(this.$api)()
                .get(url)
                .then((response) => {
                    this.days = response.data.days
                })
        },
        /**
         * Formatiert das Datum einer Monatsspalte.
         *
         * @param {string} dateString Datum als Zeichenkette.
         * @returns {string} HTML für die Spaltenüberschrift.
         */
        formatDate: function (dateString) {
            const m = moment(dateString)
            if (m.day() > 0) {
                return (
                    '<span class="special-weekday">' +
                    m.format('dd') +
                    '.</span>, ' +
                    m.format('DD.MM.YYYY')
                )
            } else {
                return m.format('DD.MM.YYYY')
            }
        },
        /**
         * Liefert die CSS-Klassen einer Monatsspalte.
         *
         * @param {CalendarDayData} day Tagesdaten der Spalte.
         * @returns {string} CSS-Klassen der Spalte.
         */
        renderClassAttribute: function (day) {
            return 'hide_buttons ' + (day.day_type === 1 ? 'limited collapsed ' : '')
        },
        /**
         * Liefert den Tooltip einer Monatsspalte.
         *
         * @param {CalendarDayData} day Tagesdaten der Spalte.
         * @returns {string} Tooltip-Text der Spalte.
         */
        renderDayTitle: function (day) {
            return day.day_type === 1
                ? moment(day.date).format('DD.MM.YYYY') + ' (Klicken, um Ansicht umzuschalten)'
                : ''
        },
    },
}
</script>

<style scoped></style>
