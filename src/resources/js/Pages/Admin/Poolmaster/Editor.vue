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
    <admin-layout :title="getTitle()">
        <template #navbar-left>
            <button
                class="btn btn-primary me-1"
                title="Speichern"
                @click="savePoolmaster"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" />
                <span class="d-none d-md-inline">Speichern</span>
            </button>
            <button
                class="btn btn-danger"
                title="Löschen"
                @click="deletePoolmaster"
            >
                <span class="d-inline d-md-none mdi mdi-delete" />
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>
        <FormSelectize
            v-model="myPoolmaster.pool_id"
            label="Pool"
            :options="pools"
        />
        <DateRangeInput
            label="Zeitraum"
            :from="myPoolmaster.start"
            :to="myPoolmaster.end"
            @input="setDateRange"
        />
    </admin-layout>
</template>

<script>
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import DateRangeInput from '../../../components/Ui/elements/DateRangeInput.vue'
import { serializePlannerDateToBerlinDateString } from '../../../helpers/plannerDates'

/**
 * Poolmaster-Einsatz mit den bearbeitbaren Feldern des Editors.
 *
 * @typedef {{
 *   id?: number | string | null,
 *   user_id?: number | string | null,
 *   pool_id?: number | string | null,
 *   start?: string | import('dayjs').Dayjs | null,
 *   end?: string | import('dayjs').Dayjs | null,
 *   [key: string]: unknown
 * }} PoolmasterView
 */

export default {
    name: 'Editor',
    components: { DateRangeInput, FormSelectize },
    props: {
        poolmaster: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        pools: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            required: true,
        },
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const poolmaster = /** @type {PoolmasterView} */ (this.poolmaster)
        const user = /** @type {{ id: number | string }} */ (this.user)
        const pools = /** @type {Array<{ id: number | string }>} */ (this.pools)

        return {
            myPoolmaster: /** @type {PoolmasterView} */ (
                poolmaster.id
                    ? {
                          start: moment(
                              /** @type {import('dayjs').ConfigType} */ (poolmaster.start),
                          ).startOf('day'),
                          end: moment(
                              /** @type {import('dayjs').ConfigType} */ (poolmaster.end),
                          ).endOf('day'),
                          ...poolmaster,
                      }
                    : {
                          id: null,
                          user_id: user.id,
                          pool_id: pools.length ? (pools[0]?.id ?? null) : null,
                          start: this.date,
                          end: moment(this.date).endOf('month'),
                      }
            ),
        }
    },
    methods: {
        getTitle() {
            if (!this.myPoolmaster.id) return 'Poolmaster:in werden'
            return 'Einsatz als Poolmaster:in bearbeiten'
        },
        /**
         * Übernimmt den gewählten Zeitraum in den Einsatz.
         *
         * @param {[string | Date | import('luxon').DateTime, string | Date | import('luxon').DateTime]} e Gewählter Zeitraum.
         * @returns {void}
         */
        setDateRange(e) {
            this.myPoolmaster.start = serializePlannerDateToBerlinDateString(e[0])
            this.myPoolmaster.end = serializePlannerDateToBerlinDateString(e[1])
        },
        /**
         * Speichert den bearbeiteten Poolmaster-Einsatz oder legt ihn neu an.
         *
         * @returns {void}
         */
        savePoolmaster() {
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (this.myPoolmaster)
            )
            if (!this.myPoolmaster.id) {
                this.$inertia.post(route('admin.poolmasters.store'), payload)
            } else {
                this.$inertia.patch(
                    route('admin.poolmaster.update', [this.myPoolmaster.id]),
                    payload,
                )
            }
        },
        /**
         * Entfernt den Poolmaster-Einsatz nach ausdrücklicher Bestätigung.
         *
         * @returns {void}
         */
        deletePoolmaster() {
            if (!this.myPoolmaster.id) window.history.back()
            if (!confirm('Willst du diese Poolmaster-Zuordnung wirklich löschen?')) return
            this.$inertia.delete(route('admin.poolmaster.destroy', [this.myPoolmaster.id]))
        },
    },
}
</script>

<style scoped></style>
