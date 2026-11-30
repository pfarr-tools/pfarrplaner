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
    <div class="stream-activator">
        <h3>{{ title }}</h3>
        <div
            v-if="broadcasts.length == 0"
            class="alert alert-warning"
        >
            Diese Liste enthält aktuell keine Livestreams.
        </div>
        <table class="table table-striped table-hover">
            <thead />
            <tbody>
                <template
                    v-for="(broadcast, key) in broadcasts"
                    :key="key"
                >
                    <tr
                        v-if="!broadcast.service"
                        title="Klicken, um auszuwählen"
                        @click="activateBroadcast(broadcast)"
                    >
                        <td>
                            {{
                                moment(broadcast.snippet.scheduledStartTime)
                                    .locale('de')
                                    .format('LLL')
                            }}<br />
                            {{ broadcast.snippet.title }}
                        </td>
                        <td>
                            <button
                                class="btn btn-success"
                                title="Diesen Livestream aktivieren"
                                @click="activateBroadcast(broadcast)"
                            >
                                <span class="mdi mdi-check" /> Aktivieren
                            </button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</template>

<script>
/**
 * Livestream aus der Liste des Troubleshooters.
 *
 * @typedef {Object} Broadcast
 * @property {number|string} id Kennung des Streams.
 * @property {unknown} [service] Zugeordneter Gottesdienst.
 * @property {{scheduledStartTime?: string, title?: string}} snippet Metadaten des Streams.
 */

export default {
    name: 'StreamActivator',
    props: {
        broadcasts: {
            /** @type { import('vue').PropType<Broadcast[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        title: {
            type: String,
            default: '',
        },
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    emits: ['close'],
    computed: {
        /**
         * Liefert den kleingeschriebenen Gemeindenamen für die Aktivierungsroute.
         *
         * @returns {string} Gemeindename in Kleinbuchstaben.
         */
        cityName() {
            const city = /** @type {{ name: string }} */ (/** @type {unknown} */ (this.city))
            return city.name.toLowerCase()
        },
    },
    methods: {
        /**
         * Aktiviert einen ausgewählten Livestream.
         *
         * @param {Broadcast} broadcast Zu aktivierender Stream.
         * @returns {void}
         */
        activateBroadcast(broadcast) {
            this.$emit('close')
            this.$inertia.post(
                route('streaming.troubleshooter.activateBroadcast', {
                    city: this.cityName,
                    broadcast: broadcast.id,
                }),
                { preserveState: false },
            )
        },
    },
}
</script>

<style scoped></style>
