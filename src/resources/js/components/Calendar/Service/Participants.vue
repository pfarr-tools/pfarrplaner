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
    <div class="service-team">
        <span
            v-if="category"
            class="designation"
            >{{ category }}:
        </span>
        <span
            v-if="predicant"
            class="need-predicant"
            >{{ labels['predicant'] }} benötigt</span
        >
        <template v-if="text">
            <span>{{ text }}</span>
        </template>
        <template v-else>
            <span
                v-for="(person, index) in participants"
                :key="index"
                ><span :class="{ me: person.id == user.id }">{{ formatName(person) }}</span
                ><span v-if="index < participants.length - 1"> | </span></span
            >
        </template>
    </div>
</template>

<script>
export default {
    name: 'CalendarServiceParticipants',
    props: {
        participants: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarPerson[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Mitwirkenden.
             */
            default: () => [],
        },
        category: {
            /** @type {import('vue').PropType<string | number>} */
            type: [String, Number],
            default: '',
        },
        predicant: {
            /** @type {import('vue').PropType<boolean | number | null>} */
            type: [Boolean, Number],
            default: false,
        },
        text: {
            type: String,
            default: '',
        },
    },
    data() {
        const pageProps = /** @type {import('../calendarTypes').CalendarPageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        return {
            nameFormat: pageProps.settings.calendar_name_format || '',
            user: pageProps.currentUser.data,
            labels: pageProps.labels,
        }
    },
    methods: {
        /**
         * Formatiert den Namen einer mitwirkenden Person entsprechend der Einstellung.
         *
         * @param {import('../calendarTypes').CalendarPerson} person Mitwirkende Person.
         * @returns {string} Formatierter Name.
         */
        formatName(person) {
            if (!person.last_name) return person.name
            if (!person.first_name) return person.name
            return [person.title, person.first_name, person.last_name].join(' ').trim()
        },
        /**
         * Übernimmt eine Änderung des Namensformats aus dem EventBus.
         *
         * @param {{ format: string }} e Ereignis mit dem neuen Namensformat.
         * @returns {void}
         */
        handeNameFormatChange(e) {
            this.nameFormat = e.format
        },
    },
}
</script>

<style scoped>
.me {
    font-weight: bold;
}
</style>
