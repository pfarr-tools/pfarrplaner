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
    <div>
        <div
            v-for="city in cities"
            :key="city.id"
            class="card mb-2"
        >
            <div class="card-body">
                <h4 class="card-title">
                    {{ city.name }}
                </h4>
            </div>
        </div>
    </div>
</template>

<script>
import { typedApi } from './LiturgyEditor/Types/ApiClient.js'

/** @typedef {import('./Calendar/calendarTypes').CalendarCity} CalendarCity */

export default {
    data() {
        return {
            cities: /** @type {CalendarCity[]} */ ([]),
        }
    },

    created() {
        this.getCities()
    },

    methods: {
        /**
         * Lädt die Liste der Gemeinden.
         *
         * @param {string} [api_url] Alternative API-URL.
         * @returns {void}
         */
        getCities(api_url) {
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
