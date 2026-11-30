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
        <FormSelectize
            label="Folgende Kirchen/GD-Orte als Streamingstandorte anzeigen"
            multiple
            :options="locations"
            :settings="{ searchField: ['name'] }"
            :model-value="myConfig['locations']"
            @update:model-value="updateConfig('locations', $event)"
        />
    </div>
</template>

<script>
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'StreamingTabConfig',
    components: { FormSelectize },
    props: {
        tab: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    emits: ['update:config'],
    data() {
        // Die Konfiguration wird lokal vorgehalten und über update:config nach oben
        // gemeldet; die Objektreferenz bleibt zur Wahrung des übergeordneten Zustands erhalten.
        const tab = /** @type {{ config?: Record<string, unknown> } | null} */ (
            /** @type {unknown} */ (this.tab)
        )
        return {
            myConfig: /** @type {Record<string, unknown>} */ (tab?.config || {}),
        }
    },
    watch: {
        'tab.config': {
            deep: true,
            handler(config) {
                this.myConfig = config || {}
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
