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
    <div class="cases-tab-config">
        <FormInput
            label="Titel"
            :model-value="myConfig.title ?? null"
            @update:model-value="updateConfig('title', $event)"
        />
        <FormSelectize
            label="Kasualien für folgende Gemeinden anzeigen"
            multiple
            :options="cities"
            :settings="{ searchField: ['name'] }"
            :model-value="myConfig.includeCities"
            @update:model-value="updateConfig('includeCities', $event)"
        />
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'

/**
 * Konfiguration des Kasualien-Tabs.
 *
 * @typedef {{
 *   title?: string | null,
 *   includeCities?: unknown[],
 *   [key: string]: unknown,
 * }} CasesTabConfiguration
 */

export default {
    name: 'CasesTabConfig',
    components: { FormSelectize, FormInput },
    props: {
        tab: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        cities: {
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    emits: ['update:config'],
    data() {
        // Die Konfiguration wird lokal vorgehalten und über update:config nach oben
        // gemeldet; die Objektreferenz bleibt zur Wahrung des übergeordneten Zustands erhalten.
        return {
            myConfig: /** @type {CasesTabConfiguration} */ (
                /** @type {unknown} */ (this.tab['config'] || {})
            ),
        }
    },
    watch: {
        'tab.config': {
            deep: true,
            handler(config) {
                this.myConfig = /** @type {CasesTabConfiguration} */ (
                    /** @type {unknown} */ (config || {})
                )
            },
        },
    },
    methods: {
        /**
         * Übernimmt eine Einstellung lokal und meldet die geänderte Konfiguration nach oben.
         *
         * @param {string} key Name der Einstellung.
         * @param {unknown} value Neuer Wert der Einstellung.
         * @returns {void}
         */
        updateConfig(key, value) {
            this.myConfig[key] = value
            this.$emit('update:config', { ...this.myConfig })
        },
    },
}
</script>

<style scoped></style>
