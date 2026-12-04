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
            v-model="myConfig.ministries"
            label="Zeige mir alle Gottesdienste mit leeren Feldern für folgende Dienste"
            multiple
            :options="myMinistries"
            :settings="{ searchField: ['name'] }"
        />
        <FormSelectize
            v-model="myConfig.locations"
            label="Auf folgende Orte beschränken"
            multiple
            :options="locations"
            :settings="{ searchField: ['name'] }"
        />
    </div>
</template>

<script>
import FormSelectize from '../../Ui/forms/FormSelectize.vue'

/** @typedef {{ ministries?: Array<string | number>, locations?: Array<string | number> }} MissingEntriesConfig */

export default {
    name: 'MissingEntriesTabConfig',
    components: { FormSelectize },
    props: {
        tab: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        ministries: {
            /** @type {import('vue').PropType<Record<string, string>>} */
            type: Object,
            /** Ohne übergebene Dienste bleibt die Auswahl leer. */
            default: () => ({}),
        },
        locations: {
            type: Array,
            /** Ohne übergebene Orte bleibt die Auswahl leer. */
            default: () => [],
        },
    },
    data() {
        const myMinistries = /** @type {Array<{ id: string, name: string }>} */ ([])
        Object.entries(this.ministries).forEach((ministry) => {
            myMinistries.push({ id: ministry[1], name: ministry[1] })
        })
        return {
            myMinistries: myMinistries,
            myConfig: /** @type {MissingEntriesConfig} */ (this.tab['config'] || {}),
        }
    },
}
</script>

<style scoped></style>
