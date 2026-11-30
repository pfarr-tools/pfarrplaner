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
    <td
        valign="top"
        class="calendar-cell"
        :class="{
            now: false, // TODO: next day
        }"
    >
        <div class="celldata">
            <template v-if="loading">
                <CalendarServiceSkeleton
                    v-for="index in skeletonCount"
                    :key="'skeleton_' + index"
                />
            </template>
            <div
                v-for="(service, index) in calendarServices"
                :key="service.id"
            >
                <CalendarService
                    :key="service.id"
                    :service="service"
                    :index="index"
                    :city="calendarCity"
                    :target-mode="targetMode"
                    :target="calendarTarget"
                    @deleted="forwardDeletedService"
                />
            </div>
        </div>
    </td>
</template>
<script>
import CalendarService from './Service.vue'
import CalendarServiceSkeleton from './Service/Skeleton.vue'

export default {
    name: 'CalendarCell',
    components: { CalendarServiceSkeleton, CalendarService },
    props: {
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        day: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        services: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        targetMode: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        target: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        loading: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
    },
    emits: ['deleted'],
    computed: {
        /**
         * Stellt die Gottesdienste mit dem vom Kalender erwarteten Typ bereit.
         *
         * @returns {import('./calendarTypes').CalendarService[]} Typisierte Gottesdienste.
         */
        calendarServices() {
            return /** @type {import('./calendarTypes').CalendarService[]} */ (
                /** @type {unknown} */ (this.services)
            )
        },
        /**
         * Stellt die Gemeinde mit dem vom Kalender erwarteten Typ bereit.
         *
         * @returns {import('./calendarTypes').CalendarCity} Typisierte Gemeinde.
         */
        calendarCity() {
            return /** @type {import('./calendarTypes').CalendarCity} */ (
                /** @type {unknown} */ (this.city)
            )
        },
        /**
         * Stellt das Zuordnungsziel mit dem vom Kalender erwarteten Typ bereit.
         *
         * @returns {import('./calendarTypes').CalendarTarget} Typisiertes Ziel.
         */
        calendarTarget() {
            return /** @type {import('./calendarTypes').CalendarTarget} */ (
                /** @type {unknown} */ (this.target)
            )
        },
        skeletonCount() {
            return this.calendarCity.is_org ? 3 : 2
        },
    },
    methods: {
        /**
         * Leitet das Löschen eines Gottesdienstes an die Elternkomponente weiter.
         *
         * @param {import('./calendarTypes').CalendarService} payload Gelöschter Gottesdienst.
         * @returns {void}
         */
        forwardDeletedService(payload) {
            this.$emit('deleted', payload)
        },
    },
}
</script>
<style scoped>
.calendar-cell {
    padding: 0;
}

.city-loading {
    text-align: center;
    background-color: transparent !important;
    color: lightgray !important;
    font-size: 3em !important;
}
</style>
