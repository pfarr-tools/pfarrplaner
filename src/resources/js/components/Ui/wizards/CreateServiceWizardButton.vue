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

<script>
/**
 * @typedef {Object} WizardCity
 * @property {number|string} id Identifier of the city.
 * @property {string} name Displayed name of the city.
 */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'CreateServiceWizardButton',
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        type: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        date: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        events: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        title: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
    },
    /**
     * Initialisiert Button-Darstellung und ein optionales, gültiges Datum.
     *
     * @returns {{ myClass: string, myDate: string | null, myTitle: string }}
     */
    data() {
        const parsedDate = this.date ? moment(this.date) : null

        return {
            myClass: this.type ? 'btn-' + this.type : 'btn-light',
            myDate: parsedDate?.isValid() ? parsedDate.format('YYYY-MM-DD') : null,
            myTitle: this.title || (this.events ? 'Veranstaltung anlegen' : 'Gottesdienst anlegen'),
        }
    },
    computed: {
        /**
         * Liefert die Städte in der für die Auswahl benötigten Form.
         *
         * @returns {WizardCity[]} Auswählbare Städte.
         */
        typedCities() {
            return /** @type {WizardCity[]} */ (this.cities)
        },
    },
    methods: {
        /**
         * Open the creation form for the selected city.
         *
         * @param {WizardCity} city City the new entry belongs to.
         * @returns {void}
         */
        createNewEntry(city) {
            if (!this.events) {
                this.$inertia.get(route('service.create', { city: city.id, date: this.myDate }))
            } else {
                this.$inertia.get(
                    route('event.create', {
                        filter: 'city:' + city.id,
                        date: this.myDate ? moment(this.myDate).format('YYYY-MM') : null,
                    }),
                )
            }
        },
    },
}
</script>

<template>
    <div class="createServiceWizardButton">
        <inertia-link
            v-if="cities.length == 1"
            class="btn me-1"
            :class="myClass"
            :title="myTitle"
            :href="route('service.create', { city: typedCities[0]?.id, date: myDate })"
        >
            <span class="mdi mdi-church" />
            <span class="d-none d-md-inline">{{ myTitle }}</span>
        </inertia-link>
        <div
            v-if="cities.length > 1"
            class="dropdown"
        >
            <button
                v-if="cities.length > 1"
                type="button"
                class="btn dropdown-toggle me-1"
                :class="myClass"
                :title="myTitle"
                data-bs-toggle="dropdown"
                aria-haspopup="true"
                aria-expanded="false"
            >
                <span class="mdi mdi-church" />
                <span class="d-none d-md-inline">{{ myTitle }}</span>
                <span class="visually-hidden">Weitere Optionen aufklappen</span>
            </button>
            <div class="dropdown-menu p-1">
                <button
                    v-for="city in typedCities"
                    :key="city.name + city.id"
                    type="button"
                    class="dropdown-item"
                    @click="createNewEntry(city)"
                >
                    {{ city.name }}
                </button>
                <hr
                    v-if="!events"
                    class="dropdown-divider"
                />
                <inertia-link
                    v-if="!events"
                    class="dropdown-item"
                    :href="route('inputs.setup', { input: 'multipleServices' })"
                >
                    Mehrere Gottesdienste auf einmal anlegen...
                </inertia-link>
            </div>
        </div>
    </div>
</template>

<style scoped></style>
