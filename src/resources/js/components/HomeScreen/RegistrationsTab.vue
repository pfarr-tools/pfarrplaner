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
    <div
        v-if="count == 0"
        class="alert alert-info"
    >
        Zur Zeit gibt es keine Gottesdienste mit Anmeldungen.
    </div>
    <FakeTable
        v-else
        :columns="[2, 4, 2, 4]"
        :headers="['Gottesdienst', 'Informationen zum Gottesdienst', 'Plätze', '']"
        collapsed-header="Gottesdienste"
    >
        <div
            v-for="(service, serviceIndex) in services"
            :key="serviceIndex"
            class="row mb-3 p-1"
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
            <div class="col-md-2">
                {{ service.freeSeatsText }}
            </div>
            <div class="col-md-4 text-end">
                <NavButton
                    :href="route('seatfinder', { service: service.slug })"
                    title="Anmeldung hinzufügen"
                    type="success"
                    icon="mdi mdi-ticket"
                >
                    Neue Anmeldung
                </NavButton>
                <NavButton
                    type="light"
                    icon="mdi mdi-ticket"
                    title="Anmeldungen anzeigen"
                    :href="route('service.edit', { service: service.slug, tab: 'registrations' })"
                >
                    <span class="d-none d-md-inline">Anmeldungen</span>
                    <span
                        v-if="(service.bookings || []).length > 0"
                        class="badge bg-info"
                        >{{ (service.bookings || []).length }}</span
                    >
                </NavButton>
                <a
                    :href="route('booking.finalize', [service.id])"
                    title="Anmeldeliste ausgeben"
                    class="btn btn-light"
                    ><span class="mdi mdi-clipboard-check" />
                    <span class="d-none d-md-inline">Anmeldeliste</span>
                </a>
            </div>
        </div>
    </FakeTable>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import DetailsInfo from '../Service/DetailsInfo.vue'
import NavButton from '../Ui/buttons/NavButton.vue'
export default {
    name: 'RegistrationsTab',
    components: { NavButton, DetailsInfo, FakeTable },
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
        services: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenService[]>} */
            type: Array,
            /** Ohne übergebene Dienste werden keine Anmeldungen angezeigt. */
            default: () => [],
        },
        count: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
    },
}
</script>

<style scoped></style>
