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
    <div class="calendar-month calendar-vertical">
        <table class="table table-bordered">
            <thead>
                <tr>
                    <th />
                    <th
                        v-for="city in cities"
                        :key="city.id"
                    >
                        {{ city.name.substr(0, 5) }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="day in days"
                    :key="day.date"
                >
                    <th :title="dayTooltip(day)">
                        <span
                            class="badge"
                            :class="dayBadgeClass(day)"
                        >
                            {{ moment(day.date).locale('de').format('ddd DD') }}
                        </span>
                        <div
                            v-if="liturgyTitle(day)"
                            class="liturgy"
                        >
                            {{ liturgyTitle(day) }}
                        </div>
                    </th>
                    <td
                        v-for="city in cities"
                        :key="city.id"
                        class="day-cell"
                        @click="goToDay(day.date, city.id)"
                    >
                        <div v-if="city.loading">
                            <span class="mdi mdi-spin mdi-loading" />
                        </div>
                        <div
                            v-for="service in getServices(city, day)"
                            :key="service.id"
                            class="service-info"
                            :class="{
                                mine: service.isMine,
                                funeral: (service.funerals || []).length > 0,
                            }"
                        >
                            <div>{{ service.timeText }}</div>
                            <div>{{ service.locationText }}</div>
                        </div>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
export default {
    name: 'CalendarPaneMobile',
    props: {
        date: {
            /** @type { import('vue').PropType<any> } */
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
        loading: Boolean,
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
            if (this.services[city.id] === undefined || this.services[city.id] === null) return []
            if (
                this.services[city.id][day.date] === undefined ||
                this.services[city.id][day.date] === null
            )
                return []
            return this.services[city.id][day.date]
        },
        /**
         * Liefert die liturgische Bezeichnung eines Tages.
         *
         * @param {import('../calendarTypes').CalendarDayData} day Tag.
         * @returns {string} Liturgische Bezeichnung.
         */
        liturgyTitle(day) {
            const liturgy = Array.isArray(day.liturgy) ? day.liturgy[0] : day.liturgy
            return liturgy?.title || ''
        },
        /**
         * Gibt die CSS-Klasse des Tagesabzeichens zurück.
         *
         * @param {import('../calendarTypes').CalendarDayData} day Tag.
         * @returns {string} CSS-Klasse.
         */
        dayBadgeClass(day) {
            if (moment(day.date).isoWeekday() === 7) return 'badge-danger'
            return 'badge-light'
        },
        /**
         * Erzeugt den Tooltip eines Tages.
         *
         * @param {import('../calendarTypes').CalendarDayData} day Tag.
         * @returns {string} Tooltip-Text.
         */
        dayTooltip(day) {
            const items = [moment(day.date).locale('de').format('dddd, DD. MMMM YYYY')]
            const liturgyTitle = this.liturgyTitle(day)
            if (liturgyTitle) items.push(liturgyTitle)
            return items.join('&#10;')
        },
        /**
         * Gibt die CSS-Klasse für die Gottesdienste einer Gemeinde zurück.
         *
         * @param {import('../calendarTypes').CalendarCity} city Gemeinde.
         * @param {import('../calendarTypes').CalendarDayData} day Tag.
         * @returns {string} CSS-Klasse.
         */
        servicesBadgeClass(city, day) {
            let mine = false
            this.getServices(city, day).forEach((service) => {
                mine = mine || !!service.isMine
            })
            return mine ? 'badge-success' : 'badge-secondary'
        },
        /**
         * Öffnet die Tagesansicht für eine Gemeinde.
         *
         * @param {string} dayId Datum des Tages.
         * @param {import('../calendarTypes').CalendarId} cityId Kennung der Gemeinde.
         * @returns {void}
         */
        goToDay(dayId, cityId) {
            this.$inertia.visit(route('calendar.day', { day: dayId, city: cityId }), {
                preserveScroll: false,
                preserveState: false,
            })
        },
    },
}
</script>

<style scoped>
table thead th {
}

tbody th {
    vertical-align: top;
    font-size: 0.8em;
}

.badge-light {
    background-color: white;
    border: solid 1px lightgray;
}

th .badge-info {
    background-color: #dcd0ff;
    color: black;
}

.liturgy {
    font-size: 0.6em;
}

.service-info {
    font-size: 0.5em;
    margin-bottom: 0.5rem;
}

.service-info.mine {
    background-color: lightgreen;
}

.service-info.funeral {
    background-color: lightgray;
}

.service-info.funeral.mine {
    background-color: #a9cda9;
}

td.day-cell {
    padding: 1px;
    cursor: pointer;
}

td.day-cell:hover {
    padding: 1px;
    cursor: pointer;
    background-color: lightyellow;
}
</style>
