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
    <div
        class="button-row no-print btn-toolbar"
        role="toolbar"
    >
        <div
            class="btn-group me-2"
            role="group"
        >
            <button
                v-if="numericDate > 201801"
                class="btn btn-sm btn-outline-secondary"
                title="Einen Monat zurück"
                @click.prevent.stop="navigate(moment(date).subtract(1, 'months').format('YYYY-MM'))"
            >
                <span class="mdi mdi-chevron-left" />
            </button>
            <button
                class="btn btn-sm btn-outline-secondary"
                @click.prevent.stop="today"
            >
                <span class="mdi mdi-calendar-today" /><span class="d-none d-md-inline">
                    Gehe zu Heute
                </span>
            </button>

            <!-- TODO month / year dropdown -->
            <div
                class="btn-group"
                role="group"
            >
                <button
                    id="btnGroupDrop1"
                    type="button"
                    class="btn btn-sm btn-outline-secondary dropdown-toggle"
                    data-bs-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    {{ moment(date).format('MMMM') }}
                </button>
                <div
                    class="dropdown-menu"
                    aria-labelledby="btnGroupDrop1"
                >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-01')"
                        >Januar</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-02')"
                        >Februar</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-03')"
                        >März</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-04')"
                        >April</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-05')"
                        >Mai</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-06')"
                        >Juni</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-07')"
                        >Juli</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-08')"
                        >August</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-09')"
                        >September</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-10')"
                        >Oktober</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-11')"
                        >November</a
                    >
                    <a
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(moment(date).format('YYYY') + '-12')"
                        >Dezember</a
                    >
                </div>
            </div>
            <div
                class="btn-group"
                role="group"
            >
                <button
                    id="btnGroupDrop2"
                    type="button"
                    class="btn btn-sm btn-outline-secondary dropdown-toggle"
                    data-bs-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    {{ moment(date).format('YYYY') }}
                </button>
                <div
                    class="dropdown-menu"
                    aria-labelledby="btnGroupDrop2"
                >
                    <a
                        v-for="year in years"
                        :key="year"
                        class="dropdown-item"
                        href="#"
                        @click.prevent.stop="navigate(year + '-' + moment(date).format('MM'))"
                        >{{ year }}
                    </a>
                </div>
            </div>
            <button
                v-if="numericDate > 201801"
                class="btn btn-sm btn-outline-secondary"
                title="Einen Monat weiter"
                @click.prevent.stop="navigate(moment(date).add(1, 'months').format('YYYY-MM'))"
            >
                <span class="mdi mdi-chevron-right" />
            </button>
        </div>

        <CreateServiceWizardButton
            v-if="canCreate"
            :key="moment(date).toISOString() + calendarMode"
            type="success"
            :cities="creatableCities"
            class="ms-2 me-2"
            :date="date ? moment(date).format('YYYY-MM-DD') : null"
            :events="!(calendarMode == 'services')"
        />

        <NavButton
            v-if="calendarMode == 'services'"
            class="me-2"
            :type="targetMode ? 'warning' : 'outline-secondary'"
            :icon="
                targetMode
                    ? target.exclusive
                        ? 'mdi mdi-account-convert-outline'
                        : 'mdi mdi-account-arrow-down-outline'
                    : 'mdi mdi-target-account'
            "
            :force-no-text="!targetMode"
            force-icon
            :title="
                'Benutzer schnell zuordnen' +
                (targetMode
                    ? ' (' + targetTitle() + (target.exclusive ? ', überschreiben' : '') + ')'
                    : '')
            "
            @click="$emit('toggle-target-mode', !targetMode)"
        >
            {{ targetTitle() }}
        </NavButton>

        <NavButton
            type="outline-secondary"
            icon="mdi mdi-email"
            force-icon
            :href="route('reports.setup', { report: 'ministryRequest' })"
        >
            Anfrage senden
        </NavButton>
    </div>
</template>

<script>
import NavButton from '../../Ui/buttons/NavButton.vue'
import CreateServiceWizardButton from '../../Ui/wizards/CreateServiceWizardButton.vue'

export default {
    name: 'CalendarNavTop',
    components: { CreateServiceWizardButton, NavButton },
    props: {
        date: {
            /** @type { import('vue').PropType<Date | null> } */
            type: Date,
            required: true,
        },
        writableCities: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarCity[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste beschreibbarer Städte.
             */
            default: () => [],
        },
        years: {
            /** @type {import('vue').PropType<number[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Jahresliste.
             */
            default: () => [],
        },
        targetMode: Boolean,
        target: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarTarget>} */
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Kalenderziel ohne Ministerium.
             */
            default: () => ({ people: [], ministry: null }),
        },
        canCreate: Boolean,
        calendarMode: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        calendars: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarOption[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Kalenderliste.
             */
            default: () => [],
        },
    },
    emits: ['toggle-target-mode'],
    data() {
        return {
            numericDate: parseInt(moment(this.date).format('YYYYMM')),
            creatableCities: this.writableCities.filter((item) => !item.is_org),
        }
    },
    methods: {
        /**
         * Erzeugt die URL für einen Monat.
         *
         * @param {number} month Nummer des Monats.
         * @returns {string} Ziel-URL oder ein leerer String ohne Datum.
         */
        monthLink: function (month) {
            if (!this.date) return ''
            return route('calendar', {
                date: this.date.getFullYear() + '-' + month,
            })
        },
        /**
         * Erzeugt die URL für ein Jahr.
         *
         * @param {number} year Jahr, zu dem navigiert werden soll.
         * @returns {string} Ziel-URL oder ein leerer String ohne Datum.
         */
        yearLink: function (year) {
            if (!this.date) return ''
            return route('calendar', {
                date: year + '-' + (this.date.getUTCMonth() + 1),
            })
        },
        /**
         * Springt zum aktuellen Monat bzw. zum markierten Tag.
         *
         * @returns {void}
         */
        today() {
            if (moment(this.date).format('YYYYMM') === moment().format('YYYYMM')) {
                const el = document.getElementsByClassName('scroll-to-me')[0]
                el?.parentElement?.scrollIntoView()
                if (el) window.scroll(0, window.scrollY - 84)
            } else {
                this.navigate(moment().format('YYYY-MM'))
            }
        },
        /**
         * Beschreibt das aktuelle Ziel der schnellen Personen-Zuordnung.
         *
         * @returns {string} Beschreibung des Ziels.
         */
        targetTitle() {
            if (!this.targetMode || !this.target?.people) return ''
            /** @type {string[]} */
            const people = []
            this.target.people.forEach((person) => people.push(person.name))
            return this.target.ministry + ': ' + people.join(', ')
        },
        /**
         * Navigiert zu einem Datum.
         *
         * @param {string} targetDate Ziel-Datum im Format YYYY-MM.
         * @returns {void}
         */
        navigate(targetDate) {
            this.$inertia.get(route('calendar', { date: targetDate }))
        },
    },
}
</script>

<style scoped></style>
