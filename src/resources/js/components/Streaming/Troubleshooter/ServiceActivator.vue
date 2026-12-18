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
    <div class="service-activator">
        <h3>{{ title }}</h3>
        <div
            v-if="services.length == 0"
            class="alert alert-warning"
        >
            Diese Liste enthält aktuell keine Gottesdienste.
        </div>
        <table class="table table-striped table-hover">
            <thead />
            <tbody>
                <tr
                    v-for="service in calendarServices"
                    :key="service.id"
                    title="Klicken, um auszuwählen"
                    @click="activateServiceStream(service)"
                >
                    <td>
                        {{ moment(service.date).locale('de').format('LL') }}, {{ service.timeText
                        }}<br />
                        {{ service.locationText }}
                    </td>
                    <td>
                        <button
                            class="btn btn-success"
                            title="Diesen Gottesdienst aktivieren"
                            @click="activateServiceStream(service)"
                        >
                            <span class="mdi mdi-check" /> Aktivieren
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
export default {
    name: 'ServiceActivator',
    props: {
        services: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        actionUrls: {
            /** @type { import('vue').PropType<Record<string, Record<string, string>>> } */
            type: Object,
            /** Liefert leere URL-Karten als Standardwert. */
            default: () => ({ activateService: {} }),
        },
    },
    emits: ['close'],
    computed: {
        /**
         * Liefert die Gottesdienste mit dem konkreten Kalender-Typ.
         *
         * @returns {import('../../Calendar/calendarTypes').CalendarService[]} Gottesdienste.
         */
        calendarServices() {
            return /** @type {import('../../Calendar/calendarTypes').CalendarService[]} */ (
                /** @type {unknown} */ (this.services)
            )
        },
    },
    methods: {
        /**
         * Aktiviert den Livestream eines Gottesdienstes.
         *
         * @param {import('../../Calendar/calendarTypes').CalendarService} service Zu aktivierender Gottesdienst.
         * @returns {void}
         */
        activateServiceStream(service) {
            const urls = /** @type {Record<string, string>} */ (
                this.actionUrls['activateService'] ?? {}
            )
            const url = urls[String(service.id)]
            if (!url) return
            this.$emit('close')
            this.$inertia.post(url)
        },
    },
}
</script>

<style scoped></style>
