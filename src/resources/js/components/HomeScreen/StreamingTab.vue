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
    <div class="streaming-tab">
        <div
            v-if="troubleshooters.length"
            class="streaming-troubleshooters mb-3"
        >
            <a
                v-for="troubleshooter in troubleshooters"
                :key="troubleshooter.city"
                class="btn btn-light streaming-troubleshooter-link me-2 mb-1"
                :href="safeUrl(troubleshooter.url)"
                target="_blank"
                rel="noopener"
                :title="'Streaming-Troubleshooter für ' + troubleshooter.city + ' öffnen'"
            >
                <span class="mdi mdi-movie-open-check-outline" />
                Streaming-Troubleshooter {{ troubleshooter.city }}
            </a>
        </div>
        <div
            v-if="count == 0"
            class="alert alert-info"
        >
            Zur Zeit gibt es keine Gottesdienste, die gestreamt werden könnten.
        </div>
        <div v-else>
            <div v-if="Object.values(streams).length">
                <FakeTable
                    :columns="[2, 4, 6]"
                    :headers="['Ort', 'Aktiver Stream', 'Links']"
                    collapsed-header="Aktive Streams"
                    class="mb-4"
                >
                    <div
                        v-for="(localStreams, streamIndex) in streams"
                        :key="localStreams.city || streamIndex"
                        class="row mt-3 py-1"
                        :class="{ 'stripe-odd': streamIndex % 2 == 0 }"
                    >
                        <div class="col-md-2">
                            {{ localStreams.city }}
                        </div>
                        <div class="col-md-4">
                            <CheckedProcessItem
                                :check="localStreams.streams.length == 1"
                                positive="1 aktiver Stream"
                                :negative="
                                    localStreams.streams.length == 0
                                        ? 'Kein aktiver Stream'
                                        : 'Mehrere aktive Streams'
                                "
                            />
                            <div
                                v-for="stream in localStreams.streams"
                                :key="stream.service.id"
                                class="my-1"
                            >
                                <div>{{ stream.service['titleText'] || '' }}</div>
                                <div>
                                    {{ moment(stream.service.date).locale('de').format('LLLL') }}
                                </div>
                                <div>{{ stream.service.locationText }}</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div
                                v-if="activeStream(localStreams.streams)"
                                class="mb-1"
                            >
                                <a
                                    class="btn btn-light"
                                    :href="
                                        safeUrl(
                                            activeStream(localStreams.streams)?.service.youtube_url,
                                        )
                                    "
                                    target="_blank"
                                    title="Gehe zum Livestream auf YouTube"
                                    ><span class="mdi mdi-youtube" />
                                    <span class="d-none d-md-inline">Video</span>
                                </a>
                                <a
                                    v-if="
                                        activeStream(localStreams.streams)?.service &&
                                        dashboardUrl(activeStream(localStreams.streams)?.service)
                                    "
                                    class="btn btn-light"
                                    :href="
                                        safeUrl(
                                            dashboardUrl(
                                                activeStream(localStreams.streams)?.service,
                                            ),
                                        )
                                    "
                                    target="_blank"
                                    title="Gehe zum Live Dashboard auf YouTube"
                                    ><span class="mdi mdi-video" />
                                </a>
                                <a
                                    class="btn btn-light"
                                    :href="
                                        route('broadcast.refresh', [
                                            activeStream(localStreams.streams)?.service.id,
                                        ])
                                    "
                                    title="Beschreibung auf YouTube erneuern"
                                    ><span class="mdi mdi-sync" />
                                </a>
                            </div>
                        </div>
                    </div>
                </FakeTable>
            </div>
            <FakeTable
                :columns="[2, 4, 6]"
                :headers="['Gottesdienst', 'Informationen zum Gottesdienst', '']"
                collapsed-header="Gottesdienste"
            >
                <div
                    v-for="(service, serviceIndex) in services"
                    :key="serviceIndex"
                    class="row mt-3 p-1"
                    :class="{ 'stripe-odd': serviceIndex % 2 == 0 }"
                >
                    <div class="col-md-2">
                        <div>{{ moment(service.date).locale('de').format('LL') }}</div>
                        <div>{{ service.timeText }}</div>
                        <div>{{ service.locationText }}</div>
                    </div>
                    <div class="col-md-4">
                        <DetailsInfo :service="service" />
                    </div>
                    <div
                        :key="
                            String(service.youtube_url ?? '') +
                            String(service.creatingStream ?? false) +
                            service.id
                        "
                        class="col-md-6"
                    >
                        <div v-if="!service.youtube_url">
                            <div
                                v-if="service.city?.hasGoogleToken && !service.creatingStream"
                                class="form-class"
                            >
                                <button
                                    class="btn btn-light"
                                    @click.prevent="createLivestream(serviceIndex)"
                                >
                                    <span class="mdi mdi-youtube" /> Jetzt auf YouTube anlegen
                                </button>
                            </div>
                            <div
                                v-if="service.creatingStream"
                                :key="service.creatingStream ? 'creating' : 'idle'"
                            >
                                <div class="alert alert-info">
                                    <span class="mdi mdi-spin mdi-loading" /> Ein Livestream wird
                                    angelegt. Bitte warten...
                                </div>
                            </div>
                        </div>
                        <div v-else>
                            <a
                                class="btn btn-light"
                                :href="safeUrl(service.youtube_url)"
                                target="_blank"
                                title="Gehe zum Livestream auf YouTube"
                                ><span class="mdi mdi-youtube" />
                                <span class="d-none d-md-inline">Video</span>
                            </a>
                            <a
                                v-if="dashboardUrl(service)"
                                class="btn btn-light"
                                :href="safeUrl(dashboardUrl(service))"
                                target="_blank"
                                title="Gehe zum Live Dashboard auf YouTube"
                                ><span class="mdi mdi-video" />
                            </a>
                            <a
                                class="btn btn-light"
                                :href="route('broadcast.refresh', [service.id])"
                                title="Beschreibung auf YouTube erneuern"
                                ><span class="mdi mdi-sync" />
                            </a>
                            <button
                                class="btn btn-danger"
                                title="Livestream löschen"
                                @click.prevent="deleteBroadcast(service)"
                            >
                                <span class="mdi mdi-delete" />
                            </button>
                        </div>
                    </div>
                </div>
            </FakeTable>
        </div>
    </div>
</template>

<script>
import { safeUrl as sanitizeLinkUrl } from '@/libraries/safeUrl'
import FakeTable from '../Ui/FakeTable.vue'
import DetailsInfo from '../Service/DetailsInfo.vue'
import CheckedProcessItem from '../Ui/elements/CheckedProcessItem.vue'

export default {
    name: 'StreamingTab',
    components: { CheckedProcessItem, DetailsInfo, FakeTable },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        description: {
            type: String,
            default: '',
        },
        user: {
            type: Object,
            default: null,
        },
        settings: {
            type: Object,
            default: null,
        },
        services: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenService[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        count: {
            type: Number,
            default: null,
        },
        streams: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').StreamGroup[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        troubleshooters: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').TroubleshooterLink[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        this.services.forEach((service) => {
            service.creatingStream = false
        })
        return {}
    },
    methods: {
        /**
         * Gibt ein Linkziel nur frei, wenn es ein erlaubtes Schema verwendet.
         *
         * @param {string | null | undefined} url Zu prüfendes Linkziel.
         * @returns {string | undefined} Erlaubte URL oder undefined.
         */
        safeUrl(url) {
            return sanitizeLinkUrl(url)
        },
        /**
         * Liefert den einzigen aktiven Stream einer Ortsgruppe.
         *
         * @param {import('./homeScreenTypes').ActiveStream[]} streams Streams der Ortsgruppe.
         * @returns {import('./homeScreenTypes').ActiveStream | undefined} Aktiver Stream.
         */
        activeStream(streams) {
            return streams.length === 1 ? streams[0] : undefined
        },
        /**
         * Löscht einen Livestream nach Rückfrage.
         *
         * @param {import('./homeScreenTypes').HomeScreenService} service Gottesdienst mit Stream.
         * @returns {void}
         */
        deleteBroadcast(service) {
            if (!confirm('Willst du diesen Livestream wirklich löschen?')) return
            this.$inertia.delete(route('broadcast.delete', [service.id]), {
                preserveState: false,
            })
        },
        /**
         * Erzeugt die URL zum YouTube-Live-Dashboard, sofern ein Stream existiert.
         *
         * @param {import('./homeScreenTypes').HomeScreenService | undefined} service Gottesdienst mit Stream.
         * @returns {string | undefined} URL des Dashboards.
         */
        dashboardUrl(service) {
            if (!service?.city?.youtube_channel_url) return undefined
            if (!service.youtube_url) return undefined
            const videoId = service.youtube_url
                .replace('https://youtu.be/', '')
                .replace('https://www.youtube.com/watch?v=', '')
            return 'https://studio.youtube.com/video/' + videoId + '/livestreaming'
        },
        /**
         * Legt einen Livestream für einen Gottesdienst an.
         *
         * @param {number} serviceIndex Index des Gottesdienstes in der Liste.
         * @returns {void}
         */
        createLivestream(serviceIndex) {
            const service = this.services[serviceIndex]
            if (!service) return
            service.creatingStream = true
            this.$forceUpdate()
            window.axios
                .get(route('broadcast.create', { service: service.id, json: 1 }))
                .then((response) => response.data)
                .then(
                    /**
                     * Übernimmt die URL des neu angelegten Livestreams.
                     *
                     * @param {{ url: string }} data Antwort der Broadcast-API.
                     */
                    (data) => {
                        service.creatingStream = false
                        service.youtube_url = sanitizeLinkUrl(data.url) ?? ''
                        this.$forceUpdate()
                    },
                )
        },
    },
}
</script>

<style scoped></style>
