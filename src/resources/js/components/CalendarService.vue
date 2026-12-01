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
    <div v-if="loading || !service">
        <span class="mdi mdi-spin mdi-loading" />
    </div>
    <div
        v-else
        class="service-entry editable"
        style="cursor: pointer"
        title="Klicken, um diesen Eintrag zu bearbeiten"
        onclick=""
    >
        <template v-if="null != service.special_location">
            <div class="service-time">{{ service.timeText }} HI</div>
            <span class="separator">|</span>
            <div class="service-location">
                {{ service.special_location }}
            </div>
        </template>
        <template v-else>
            <div class="service-time">{{ service.timeText }} HO</div>
            <span class="separator">|</span>
            <div class="service-location">
                {{ service.location?.name }}
            </div>
        </template>
        <img
            v-if="service.cc"
            src="/img/cc.png"
            :title="ccInfo()"
            :alt="ccInfo()"
        />
        <div class="service-team service-pastor">
            <span class="designation">{{ labels['code_pastor'] }}: </span>
            <span
                v-if="service.need_predicant"
                class="need-predicant"
                >{{ labels['predicant'] }} benötigt</span
            >
            <span
                v-for="person in service.pastors"
                :key="person.id"
                >{{ person.name }}
            </span>
        </div>
        <div class="service-team service-organist">
            <span class="designation">{{ labels['code_organist'] }}: </span>
            <span
                v-for="person in service.organists"
                :key="person.id"
                >{{ person.name }}
            </span>
        </div>
        <div class="service-team service-sacristan">
            <span class="designation">{{ labels['code_sacristan'] }}: </span>
            <span
                v-for="person in service.sacristans"
                :key="person.id"
                >{{ person.name }}
            </span>
        </div>
        <RichText
            :html="service.descriptionText ?? null"
            tag="div"
            class="service-description"
        />
        <div class="service-description">
            <span
                v-if="service.baptisms && service.baptisms.length > 0"
                :title="service.baptismsText"
                ><span class="mdi mdi-water" />{{ service.baptisms.length }}</span
            >
        </div>
    </div>
</template>

<script>
import { typedApi } from './LiturgyEditor/Types/ApiClient.js'
import RichText from '@/components/Ui/elements/RichText.vue'

/** @typedef {import('./Calendar/calendarTypes').CalendarService} CalendarService */
/** @typedef {import('./Calendar/calendarTypes').CalendarPageProps} CalendarPageProps */

export default {
    name: 'CalendarService',
    components: { RichText },
    props: {
        serviceId: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
    },
    data() {
        return {
            service: /** @type {CalendarService | null} */ (null),
            loading: true,
        }
    },
    computed: {
        /**
         * Beschriftungen aus den von Inertia geteilten Seitendaten.
         *
         * @returns {CalendarPageProps['labels']} Beschriftungen der Kalenderansicht.
         */
        labels() {
            const pageProps = /** @type {CalendarPageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return pageProps.labels
        },
    },
    created() {
        this.getData()
    },

    methods: {
        /**
         * Lädt den Gottesdienst für die übergebene Kennung.
         *
         * @param {string} [api_url] Alternative API-URL.
         * @returns {void}
         */
        getData(api_url) {
            const url = api_url || '/api/service/' + this.serviceId
            typedApi(this.$api)()
                .get(url)
                .then((response) => {
                    this.service = response.data
                    this.loading = false
                })
        },
        /**
         * Beschreibt die parallele Kinderkirche des Gottesdienstes.
         *
         * @returns {string} Informationen zur Kinderkirche.
         */
        ccInfo: function () {
            if (!this.service) return ''
            return (
                'Parallel Kinderkirche (' +
                this.service.cc_location +
                ') zum Thema ' +
                this.service.cc_lesson +
                ': ' +
                this.service.cc_staff
            )
        },
    },
}
</script>

<style scoped></style>
