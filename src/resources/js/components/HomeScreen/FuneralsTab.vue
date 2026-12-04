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
    <div class="funerals-tab">
        <h2>{{ title }}</h2>
        <div
            v-if="!count"
            class="alert alert-info"
        >
            <span v-if="config.mine || false">Zur Zeit hast du keine Beerdigungen geplant.</span>
            <span v-else>Zur Zeit sind keine Beerdigungen geplant.</span>
        </div>
        <div v-else>
            <FakeTable
                :columns="[2, 2, 4, 3, 1]"
                collapsed-header="Beerdigungen"
                :headers="[
                    'Gottesdienst',
                    'Verstorbene:r',
                    'Informationen zur Bestattung',
                    'Dokumente',
                    '',
                ]"
            >
                <Funeral
                    v-for="(funeral, funeralIndex) in funerals"
                    :key="funeral.id"
                    :funeral="funeral"
                    :show-service="true"
                    :show-pastor="true"
                    class="mb-3 p-1"
                    :class="{ 'stripe-odd': funeralIndex % 2 == 0 }"
                />
            </FakeTable>
        </div>
    </div>
</template>

<script>
import Funeral from '../ServiceEditor/rites/Funeral.vue'
import FakeTable from '../Ui/FakeTable.vue'
export default {
    name: 'FuneralsTab',
    components: { FakeTable, Funeral },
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
        config: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenTabConfig>} */
            type: Object,
            /**
             * Standardwert für die Konfiguration des Tabs.
             */
            default: () => ({}),
        },
        funerals: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenRite[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Beerdigungen.
             */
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
