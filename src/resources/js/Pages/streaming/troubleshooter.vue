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
    <Card>
        <CardHeader>Streaming-Check</CardHeader>
        <CardBody>
            <div
                v-if="activeBroadcasts.length == 0"
                class="alert alert-danger"
            >
                <b>Problem:</b> Es ist kein aktiver Stream vorhanden.
            </div>
            <div v-if="!activator && activeBroadcasts.length == 1">
                <ActiveBroadcast
                    :broadcast="firstActiveBroadcast"
                    :action-urls="actionUrls"
                    @wrong="showActivator = true"
                />
            </div>
            <div
                v-if="activeBroadcasts.length > 1"
                class="alert alert-danger"
            >
                <b>Problem:</b> Es sind mehrere ({{ activeBroadcasts.length }}) Streams gleichzeitig
                auf aktiv gesetzt.
            </div>
            <div v-if="activator">
                <h2>Lösung:</h2>
                <ol>
                    <li>Stelle sicher, dass du keine Daten sendest.</li>
                    <li>Aktiviere den Stream für deinen Gottesdienst (siehe unten).</li>
                    <li>Starte deine Sendung.</li>
                </ol>
                <ServiceActivator
                    :services="nextServicesWithStream"
                    :action-urls="actionUrls"
                    title="Verfügbare Streams"
                    @close="showActivator = false"
                />
                <button
                    class="btn btn-light"
                    @click="showServicesWithoutStream = true"
                >
                    Mein Gottesdienst fehlt in der Liste.
                </button>
                <ServiceActivator
                    v-if="showServicesWithoutStream"
                    :services="nextServicesWithoutStream"
                    :action-urls="actionUrls"
                    title="Gottesdienste ohne bereits angelegten Stream"
                    @close="showActivator = false"
                />
                <button
                    class="btn btn-light"
                    @click="showOtherStreams = true"
                >
                    Mein Stream ist kein Gottesdienst.
                </button>
                <StreamActivator
                    v-if="showOtherStreams"
                    :broadcasts="inactiveStreams"
                    :action-urls="actionUrls"
                    title="Livestreams ohne Gottesdienst"
                    @close="showActivator = false"
                />
            </div>
        </CardBody>
    </Card>
</template>

<script>
import CardHeader from '../../components/Ui/cards/cardHeader.vue'
import CardBody from '../../components/Ui/cards/cardBody.vue'
import Card from '../../components/Ui/cards/card.vue'
import ServiceActivator from '../../components/Streaming/Troubleshooter/ServiceActivator.vue'
import StreamActivator from '../../components/Streaming/Troubleshooter/StreamActivator.vue'
import ActiveBroadcast from '../../components/Streaming/Troubleshooter/ActiveBroadcast.vue'

export default {
    name: 'Troubleshooter',
    components: { ActiveBroadcast, StreamActivator, ServiceActivator, Card, CardBody, CardHeader },
    props: {
        activeBroadcasts: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        inactiveBroadcasts: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        nextServicesWithStream: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        nextServicesWithoutStream: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        actionUrls: {
            /** @type { import('vue').PropType<Record<string, Record<string, string>>> } */
            type: Object,
            /** Liefert leere URL-Karten als Standardwert. */
            default: () => ({ activateService: {}, resetService: {}, activateBroadcast: {} }),
        },
    },
    data() {
        return {
            showActivator: false,
            showServicesWithoutStream: false,
            showOtherStreams: false,
        }
    },
    computed: {
        /**
         * Liefert den einzigen aktiven Stream in der vom Detailfeld erwarteten Struktur.
         *
         * @returns {Record<string, unknown>} Aktiver Broadcast.
         */
        firstActiveBroadcast() {
            return /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (this.activeBroadcasts[0])
            )
        },
        /**
         * Liefert die inaktiven Streams in der vom Aktivierer erwarteten Struktur.
         *
         * @returns {Array<{ id: number | string, service?: unknown, snippet: { scheduledStartTime?: string, title?: string }, [key: string]: unknown }>} Inaktive Streams.
         */
        inactiveStreams() {
            return /** @type {Array<{ id: number | string, service?: unknown, snippet: { scheduledStartTime?: string, title?: string }, [key: string]: unknown }>} */ (
                /** @type {unknown} */ (this.inactiveBroadcasts)
            )
        },
        activator() {
            return this.showActivator || this.activeBroadcasts.length !== 1
        },
    },
}
</script>

<style scoped>
table.table tr {
    cursor: pointer;
}
</style>
