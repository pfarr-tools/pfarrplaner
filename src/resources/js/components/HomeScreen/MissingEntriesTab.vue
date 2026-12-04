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
    <div class="missing-entries-tab">
        <div
            v-if="count == 0"
            class="alert alert-info"
        >
            Zur Zeit gibt es keine fehlenden Einträge.
        </div>
        <FakeTable
            v-else
            :columns="[2, 4, 4, 2]"
            :headers="['Gottesdienst', 'Details', 'Fehlende Daten', '']"
            collapsed-header="Fehlende Daten"
        >
            <div
                v-for="(service, serviceIndex) in missing"
                :key="serviceIndex"
                class="row mb-3 p-1"
                :class="{ 'stripe-odd': serviceIndex % 2 == 0 }"
            >
                <div class="col-md-2">
                    <BasicInfo :service="service" />
                </div>
                <div class="col-md-4">
                    <DetailsInfo :service="service" />
                </div>
                <div class="col-md-4">
                    <span
                        v-for="(ministry, ministryIndex) in missingMinistries(service)"
                        :key="serviceIndex + '_missing_' + ministryIndex"
                        class="badge bg-danger"
                        >{{ ministry }}</span
                    >
                </div>
                <div class="col-md-2 text-end">
                    <inertia-link
                        class="btn btn-primary"
                        :href="route('service.edit', { service: service.slug })"
                        title="Eintrag bearbeiten"
                    >
                        <span class="mdi mdi-pencil" />
                    </inertia-link>
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import DetailsInfo from '../Service/DetailsInfo.vue'
import BasicInfo from '../Service/BasicInfo.vue'
export default {
    name: 'MissingEntriesTab',
    components: { BasicInfo, DetailsInfo, FakeTable },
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
            default: null,
        },
        settings: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Ohne übergebene Einstellungen werden die Standardwerte verwendet. */
            default: () => ({}),
        },
        missing: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenService[]>} */
            type: Array,
            /** Ohne übergebene Dienste gibt es keine fehlenden Einträge. */
            default: () => [],
        },
        count: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
        config: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenTabConfig>} */
            type: Object,
            /** Ohne Konfiguration werden die Standardeinstellungen verwendet. */
            default: () => ({}),
        },
    },
    methods: {
        /**
         * Ermittelt die Dienste, bei denen Einträge fehlen.
         *
         * @param {import('./homeScreenTypes').HomeScreenService} service Gottesdienst.
         * @returns {string[]} Namen der fehlenden Dienste.
         */
        missingMinistries(service) {
            /** @type {string[]} */
            const missingMinistryItems = []
            const labels = /** @type {Record<string, string>} */ (
                /** @type {unknown} */ (this.$page.props.labels)
            )
            const ministries = this.config?.ministries || []
            ministries.forEach((ministry) => {
                let examine = null
                switch (ministry) {
                    case labels['pastor']:
                        examine = service.pastors
                        break
                    case labels['organist']:
                        examine = service.organists
                        break
                    case labels['sacristan']:
                        examine = service.sacristans
                        break
                    default:
                        examine = service.ministriesByCategory?.[ministry]
                }
                if (!examine) missingMinistryItems.push(ministry)
            })
            return missingMinistryItems
        },
    },
}
</script>

<style scoped></style>
