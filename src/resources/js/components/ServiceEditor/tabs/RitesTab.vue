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
    <div class="rites-tab">
        <div v-if="myService.weddings.length > 0">
            <h3>Trauungen</h3>
            <Wedding
                v-for="(wedding, key) in myService.weddings"
                :key="key"
                class="rite-wrapper"
                :class="{ first: true }"
                :wedding="wedding"
            />
        </div>
        <div v-if="myService.baptisms.length > 0">
            <h3>Taufen</h3>
            <Baptism
                v-for="(baptism, key) in myService.baptisms"
                :key="key"
                class="rite-wrapper"
                :class="{ first: true }"
                :baptism="baptism"
            />
        </div>
        <div v-if="myService.funerals.length > 0">
            <h3>Bestattungen</h3>
            <Funeral
                v-for="(funeral, key) in myService.funerals"
                :key="key"
                class="rite-wrapper"
                :class="{ first: true }"
                :funeral="funeral"
            />
        </div>
        <div
            v-if="
                !myService.weddings.length &&
                !myService.baptisms.length &&
                !myService.funerals.length
            "
        >
            Für diesen Gottesdienst sind noch keine Kasualien eingetragen.
        </div>
        <hr />
        <div id="rites-buttons">
            <a
                class="btn btn-default btn-light btn-rite"
                :href="serviceRoute('wedding.add')"
                >Trauung hinzufügen</a
            >
            <inertia-link
                class="btn btn-default btn-light btn-rite"
                :href="serviceRoute('baptism.add')"
            >
                Taufe hinzufügen
            </inertia-link>
            <a
                class="btn btn-default btn-light btn-rite"
                :href="serviceRoute('funeral.add')"
                >Bestattung hinzufügen</a
            >
        </div>
    </div>
</template>

<script>
import Baptism from '../rites/Baptism.vue'
import Wedding from '../rites/Wedding.vue'
import Funeral from '../rites/Funeral.vue'

/**
 * Ziggy akzeptiert für Routen mit einem einzigen Parameter auch einen
 * Skalarwert; die globale Typdeklaration ist enger als die Laufzeit-API.
 */
const routeWithScalar =
    /** @type {(name: string, parameters?: Record<string, unknown> | readonly unknown[] | string | number) => string} */ (
        /** @type {unknown} */ (route)
    )

/** @typedef {{ weddings: Record<string, unknown>[], baptisms: Record<string, unknown>[], funerals: Record<string, unknown>[], [key: string]: unknown }} RitesService Gottesdienst mit typisierten Kasualienlisten. */

export default {
    name: 'RitesTab',
    components: {
        Wedding,
        Baptism,
        Funeral,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            myService: /** @type {RitesService} */ (/** @type {unknown} */ (this.service)),
        }
    },
    methods: {
        /**
         * Baut die URL einer Kasualie-Route mit der Gottesdienstkennung.
         *
         * @param {string} name Routenname.
         * @returns {string} Route-URL.
         */
        serviceRoute(name) {
            return routeWithScalar(name, /** @type {string | number} */ (this.service['id']))
        },
        editBaptism() {},
    },
}
</script>

<style scoped>
.rite-wrapper {
    border-top: solid 1px #c7c7c7;
    padding-top: 0.25rem;
}

.rite-wrapper.first {
    border-top: 0;
    padding-top: 0;
}
</style>
