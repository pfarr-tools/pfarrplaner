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
    <div class="details-info">
        <div
            v-if="myService.titleText != 'Gottesdienst'"
            class="service-description"
        >
            <b>{{ myService.titleText }}</b>
        </div>
        <div
            v-if="
                (myService.weddings ?? []).length > 0 &&
                (can('gd-kasualien-lesen') || can('gd-kasualien-barbeiten'))
            "
            class="service-description"
        >
            <span class="mdi mdi-ring" />
            <CalendarServiceWedding
                v-for="(wedding, index) in myService.weddings ?? []"
                :key="wedding.id ?? index"
                :wedding="wedding"
                trailer=", "
                :trail="Number(index) > 0"
            />
        </div>
        <div
            v-if="
                (myService.funerals ?? []).length > 0 &&
                (can('gd-kasualien-lesen') || can('gd-kasualien-barbeiten'))
            "
            class="service-description"
        >
            <span class="mdi mdi-grave-stone" />
            <CalendarServiceFuneral
                v-for="(wedding, index) in myService.weddings ?? []"
                :key="wedding.id ?? index"
                :wedding="wedding"
                trailer=", "
                :trail="Number(index) > 0"
            />
        </div>
        <div class="service-description">
            <RichText :html="myService.descriptionText ?? null" />
        </div>
        <div
            v-if="myService.internal_remarks"
            class="service-description"
        >
            <span
                class="mdi mdi-eye-off"
                title="Anmerkung nur für den internen Gebrauch"
            />
            {{ myService.internal_remarks }}
        </div>

        <CalendarServiceParticipants
            :participants="myService.pastors ?? []"
            :category="labels['code_pastor'] ?? ''"
            :predicant="myService.need_predicant ?? false"
        />
        <CalendarServiceParticipants
            :participants="myService.organists ?? []"
            :category="labels['code_organist'] ?? ''"
            :predicant="0"
        />
        <CalendarServiceParticipants
            :participants="myService.sacristans ?? []"
            :category="labels['code_sacristan'] ?? ''"
            :predicant="0"
        />
        <CalendarServiceParticipants
            v-for="(participants, ministry) in myService.ministriesByCategory"
            :key="ministry"
            :participants="participants"
            :category="ministry"
            :predicant="0"
        />
        <div v-if="can('gd-kasualien-lesen') || can('gd-kasualien-nur-statistik')">
            <div
                v-if="(myService.baptisms ?? []).length > 0"
                class="service-description"
            >
                <span
                    class="mdi mdi-water"
                    :title="can('gd-kasualien-lesen') ? (myService.baptismsText ?? '') : ''"
                />
                {{ (myService.baptisms ?? []).length }}
            </div>
        </div>
    </div>
</template>

<script>
import CalendarServiceWedding from '../Calendar/Service/Wedding.vue'
import CalendarServiceFuneral from '../Calendar/Service/Funeral.vue'
import CalendarServiceParticipants from '../Calendar/Service/Participants.vue'
import RichText from '@/components/Ui/elements/RichText.vue'

/** @typedef {import('../Calendar/calendarTypes').CalendarPageProps} CalendarPageProps */

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

export default {
    name: 'DetailsInfo',
    components: {
        CalendarServiceParticipants,
        CalendarServiceFuneral,
        CalendarServiceWedding,
        RichText,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        /** @type {import('../Calendar/calendarTypes').CalendarService} */
        const myService = /** @type {import('../Calendar/calendarTypes').CalendarService} */ (
            /** @type {unknown} */ (this.service)
        )
        /** @type {Record<string, import('../Calendar/calendarTypes').CalendarPerson[]>} */
        const ministries = Array.isArray(myService.ministriesByCategory)
            ? {}
            : (myService.ministriesByCategory ?? {})
        myService.ministriesByCategory = ministries
        /** @type {{ default_ministries?: string[] }} */
        const city = /** @type {{ default_ministries?: string[] }} */ (
            /** @type {unknown} */ (myService.city ?? {})
        )
        const defaultMinistries = city.default_ministries ?? []
        defaultMinistries.forEach((ministry) => {
            if (!ministries[ministry]) ministries[ministry] = []
        })

        return {
            myService,
        }
    },
    computed: {
        /**
         * Liefert die Beschriftungen aus den von Inertia geteilten Seitendaten.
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
    methods: {
        /**
         * Prüft eine Berechtigung über das global registrierte LaravelPermission-Plugin.
         *
         * @param {string} permission Zu prüfende Berechtigung.
         * @returns {boolean} Ob die Berechtigung erteilt ist.
         */
        can(permission) {
            const plugin = /** @type {{ $can: (permission: string) => boolean }} */ (
                /** @type {unknown} */ (this)
            )
            return plugin.$can(permission)
        },
    },
}
</script>

<style scoped></style>
