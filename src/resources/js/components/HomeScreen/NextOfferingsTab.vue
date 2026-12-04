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
    <div class="next-offerings-tab">
        <h2>{{ title }}</h2>
        <p>Angezeigt werden die Gottesdienste der nächsten 2 Monate.</p>
        <FakeTable
            :columns="[2, 4, 4, 2]"
            :headers="['Gottesdienst', 'Infos zum Gottesdienst', 'Opfer', '']"
            collapsed-header="Gottesdienste"
        >
            <div
                v-for="(service, serviceIndex) in services"
                :key="serviceIndex"
                :class="{ 'stripe-odd': serviceIndex % 2 == 0 }"
                class="row mb-3 p-1"
            >
                <div class="col-md-2">
                    <BasicInfo :service="service" />
                </div>
                <div class="col-md-4">
                    <DetailsInfo :service="service" />
                </div>
                <div class="col-md-4">
                    <div v-if="can('gd-opfer-lesen') || can('gd-opfer-bearbeiten')">
                        <div>{{ service['offering_goal'] }}</div>
                        <div
                            v-if="service['offerings_counter1'] || service['offerings_counter2']"
                            style="font-size: 0.8em"
                        >
                            <div>{{ service['offerings_counter1'] }}</div>
                            <div>{{ service['offerings_counter2'] }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-md-2 text-end">
                    <inertia-link
                        class="btn btn-light"
                        title="Im Kalender ansehen"
                        :href="route('calendar', moment(service.date).format('YYYY-MM'))"
                    >
                        <span class="mdi mdi-calendar" />
                    </inertia-link>
                    <inertia-link
                        class="btn btn-primary"
                        title="Gottesdienst bearbeiten"
                        :href="route('service.edit', { service: service.slug })"
                    >
                        <span class="mdi mdi-pencil" />
                    </inertia-link>
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import BasicInfo from '../Service/BasicInfo.vue'
import FakeTable from '../Ui/FakeTable.vue'
import DetailsInfo from '../Service/DetailsInfo.vue'

export default {
    name: 'NextOfferingsTab',
    components: { BasicInfo, FakeTable, DetailsInfo },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        description: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        settings: {
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        services: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenService[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der kommenden Gottesdienste.
             */
            default: () => [],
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
