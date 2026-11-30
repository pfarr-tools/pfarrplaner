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
        <span
            v-for="city in allCities"
            :key="city.id"
            class="badge me-1"
            :class="city.badge"
            >{{ city.name }}</span
        >
    </div>
</template>

<script>
/**
 * @typedef {Object} AccessCity
 * @property {number|string} id Identifier of the city.
 * @property {string} name Displayed name of the city.
 *
 * @typedef {Object} CityBadge
 * @property {number|string} id Identifier of the city.
 * @property {string} name Displayed name of the city.
 * @property {string} badge CSS class describing the access level.
 *
 * @typedef {Object} UserWithCities
 * @property {AccessCity[]} admin_cities Cities the user administers.
 * @property {AccessCity[]} writable_cities Cities the user may write to.
 * @property {AccessCity[]} cities Cities the user belongs to.
 */

export default {
    name: 'CitiesWithAccess',
    props: {
        user: {
            /** @type {import('vue').PropType<UserWithCities>} */
            type: Object,
            required: true,
        },
    },
    data() {
        const props = /** @type {{data: {cities: Array<number|string>, isAdmin?: boolean}}} */ (
            /** @type {Record<string, unknown>} */ (this.$page.props)['currentUser']
        )
        return {
            visibleCities: props.data.cities,
            currentUserIsAdmin: Boolean(props.data.isAdmin),
        }
    },
    computed: {
        /**
         * Cities the displayed user has access to, grouped by level.
         *
         * @returns {CityBadge[]}
         */
        allCities() {
            /** @type {Record<string, CityBadge>} */
            const cities = {}
            /**
             * Register cities with their access level badge.
             *
             * @param {AccessCity[]} list Cities to register.
             * @param {string} badge Access level CSS class.
             * @returns {void}
             */
            const addCities = (list, badge) => {
                list.forEach((city) => {
                    if (cities[city.name] === undefined)
                        cities[city.name] = { name: city.name, badge, id: city.id }
                })
            }
            addCities(this.user.admin_cities, 'bg-admin')
            addCities(this.user.writable_cities, 'bg-success')
            addCities(this.user.cities, 'bg-warning')

            const values = Object.values(cities)
            if (this.currentUserIsAdmin) return values
            return values.filter((city) => this.visibleCities.includes(city.id))
        },
    },
}
</script>

<style scoped>
.bg-admin {
    background-color: purple;
    color: white;
}
</style>
