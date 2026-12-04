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
    <div class="funerals-tab-config">
        <FormCheck
            label="Nur meine eigenen Beerdigungen anzeigen"
            :model-value="myConfig.mine"
            @update:model-value="updateConfig('mine', $event)"
        />
        <FormCheck
            label="Späteste Beerdigungstermine zuerst anzeigen"
            :model-value="myConfig.newestFirst"
            @update:model-value="updateConfig('newestFirst', $event)"
        />
        <FormCheck
            label="Ins Kirchenbuch eingetragene Beerdigungen ausblenden"
            :model-value="myConfig.excludeProcessed"
            @update:model-value="updateConfig('excludeProcessed', $event)"
        />
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'

/** @typedef {{ mine?: boolean, newestFirst?: boolean, excludeProcessed?: boolean, [key: string]: unknown }} FuneralsConfig */

export default {
    name: 'FuneralsTabConfig',
    components: { FormCheck },
    props: {
        tab: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    emits: ['update:config'],
    data() {
        // Die Konfiguration wird lokal vorgehalten und über update:config nach oben
        // gemeldet; die Objektreferenz bleibt zur Wahrung des übergeordneten Zustands erhalten.
        const config = /** @type {FuneralsConfig} */ (
            /** @type {unknown} */ (this.tab['config'] || {})
        )

        return {
            myConfig: config,
        }
    },
    watch: {
        'tab.config': {
            deep: true,
            /**
             * Übernimmt eine extern geänderte Konfiguration in die lokale Kopie.
             *
             * @param {FuneralsConfig} config Neue Konfiguration des Reiters.
             * @returns {void}
             */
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
