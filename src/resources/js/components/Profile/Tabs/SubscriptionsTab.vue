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
    <div class="subscriptions-tab">
        <FakeTable
            :columns="[4, 8]"
            collapsed-header="Kirchengemeinde"
            :headers="['Kirchengemeinde', 'Benachrichtigungseinstellungen']"
        >
            <div
                v-for="(city, cityKey) in typedCities"
                :key="cityKey"
                class="row p-2"
            >
                <div class="col-md-4 text-bold">
                    {{ city.name }}
                </div>
                <div class="col-md-8">
                    <FormSelectize
                        :options="mySubScriptionOptions"
                        :model-value="mySubscriptions[city.id]"
                        :settings="{ searchField: ['name'], valueField: 'id' }"
                        @update:model-value="updateSubscription(city.id, $event)"
                    />
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import FakeTable from '../../Ui/FakeTable.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'

/**
 * Kirchengemeinde mit den für die Benachrichtigungen genutzten Feldern.
 *
 * @typedef {{ id: number | string, name: string, [key: string]: unknown }} SubscriptionCity
 */

export default {
    name: 'SubscriptionsTab',
    components: { FormSelectize, FakeTable },
    props: {
        subscriptions: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    emits: ['update:subscriptions'],
    data() {
        return {
            // Die Zuordnungen werden lokal vorgehalten und über update:subscriptions
            // nach oben gemeldet; die Objektreferenz bleibt zum Erhalt des Zustands erhalten.
            mySubscriptions: /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (this.subscriptions || {})
            ),
            mySubScriptionOptions: [
                { id: 0, name: 'keine Benachrichtigungen' },
                { id: 1, name: 'nur eigene Gottesdienste' },
                { id: 2, name: 'alle Gottesdienste' },
                { id: 4, name: 'nur bei Zeit-/Datumsänderungen' },
            ],
        }
    },
    computed: {
        /**
         * Liefert die Gemeinden mit konkretem Elementtyp für die Anzeige.
         *
         * @returns {SubscriptionCity[]} Gefilterte Gemeinden.
         */
        typedCities() {
            return /** @type {SubscriptionCity[]} */ (
                this.cities.filter(
                    (city) => Boolean(city) && typeof city === 'object' && !Array.isArray(city),
                )
            )
        },
    },
    watch: {
        subscriptions: {
            deep: true,
            handler(subscriptions) {
                this.mySubscriptions = /** @type {Record<string, unknown>} */ (
                    /** @type {unknown} */ (subscriptions || {})
                )
            },
        },
    },
    methods: {
        /**
         * Übernimmt die Benachrichtigungseinstellung einer Gemeinde lokal und meldet sie nach oben.
         *
         * @param {number | string} cityId Kennung der Kirchengemeinde.
         * @param {unknown} value Neuer Benachrichtigungswert.
         * @returns {void}
         */
        updateSubscription(cityId, value) {
            this.mySubscriptions[cityId] = value
            this.$emit('update:subscriptions', { ...this.mySubscriptions })
        },
    },
}
</script>

<style scoped></style>
