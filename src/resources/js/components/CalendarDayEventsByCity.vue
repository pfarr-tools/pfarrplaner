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
    <div v-if="loading">
        <span class="mdi mdi-spin mdi-loading" />
    </div>
    <div v-else>
        <CalendarService
            v-for="service in services"
            :key="service"
            :service-id="service"
        />
        <a
            class="btn btn-success btn-sm btn-add-day"
            title="Neuen Gottesdiensteintrag hinzufügen"
            :href="serviceAddRoute()"
            ><span class="mdi mdi-plus"
        /></a>
    </div>
</template>

<script>
import CalendarService from './CalendarService.vue'
import { typedApi } from './LiturgyEditor/Types/ApiClient.js'

/** @typedef {import('./Calendar/calendarTypes').CalendarId} CalendarId */

export default {
    name: 'CalendarDayEventsByCity',
    components: { CalendarService },
    props: {
        day: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        return {
            services: /** @type {CalendarId[]} */ ([]),
            loading: true,
        }
    },

    created() {
        this.getData()
    },

    methods: {
        /**
         * Lädt die Gottesdienstkennungen für den Tag und die Gemeinde.
         *
         * @param {string} [api_url] Alternative API-URL.
         * @returns {void}
         */
        getData(api_url) {
            const url =
                api_url ||
                route('api.services.byDayAndCity', {
                    day: this.day?.['date'],
                    city: this.city?.['id'],
                })
            typedApi(this.$api)()
                .get(url)
                .then((response) => {
                    this.services = response.data
                    this.loading = false
                })
        },
        serviceAddRoute: function () {
            return route('services.add', {
                day: this.day?.['id'],
                city: this.city?.['id'],
            })
        },
    },
}
</script>

<style scoped></style>
