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
    <div class="cases-tab">
        <h2>Beerdigungen</h2>
        <div
            v-if="!funeralsCount"
            class="alert alert-info"
        >
            <span>Es sind keine Beerdigungen eingetragen.</span>
        </div>
        <div v-else>
            <FakeTable
                :columns="[2, 2, 4, 3, 1]"
                collapsed-header="Beerdigungen"
                :headers="[
                    'Gottesdienst',
                    'Verstorbene:r',
                    'Informationen zur Bestattung',
                    'Details',
                    '',
                ]"
            >
                <Funeral
                    v-for="(funeral, funeralIndex) in funerals"
                    :key="'case_funeral_' + funeral.id + '_' + funeralIndex"
                    :funeral="funeral"
                    :show-service="true"
                    :show-pastor="true"
                    class="row mb-3 p-1"
                    :class="{ 'stripe-odd': funeralIndex % 2 == 0 }"
                />
            </FakeTable>
        </div>
        <hr />
        <h2>Trauungen</h2>
        <div
            v-if="!weddingsCount"
            class="alert alert-info"
        >
            <span>Es sind keine Trauungen eingetragen.</span>
        </div>
        <div v-else>
            <FakeTable
                :columns="[2, 2, 4, 3, 1]"
                collapsed-header="Trauungen"
                :headers="[
                    'Gottesdienst',
                    'Hochzeitspaar',
                    'Informationen zur Trauung',
                    'Details',
                    '',
                ]"
            >
                <Wedding
                    v-for="(wedding, weddingIndex) in weddings"
                    :key="'case_wedding_' + wedding.id + '_' + weddingIndex"
                    :wedding="wedding"
                    :show-service="true"
                    :show-pastor="true"
                    class="mb-3 p-1"
                    :class="{ 'stripe-odd': weddingIndex % 2 == 0 }"
                />
            </FakeTable>
        </div>
        <hr />
        <h2>Taufen</h2>
        <div
            v-if="!baptismsCount"
            class="alert alert-info"
        >
            <span>Es sind keine Taufen eingetragen.</span>
        </div>
        <div v-else>
            <FakeTable
                :columns="[2, 2, 4, 3, 1]"
                collapsed-header="Taufen"
                :headers="['Gottesdienst', 'Täufling', 'Informationen zur Taufe', 'Details', '']"
            >
                <Baptism
                    v-for="(baptism, baptismIndex) in baptisms"
                    :key="'case_baptism_' + baptism.id + '_' + baptismIndex"
                    :baptism="baptism"
                    :show-service="true"
                    :show-pastor="true"
                    class="mb-3 p-1"
                    :class="{ 'stripe-odd': baptismIndex % 2 == 0 }"
                />
            </FakeTable>
        </div>
    </div>
</template>

<script>
import FakeTable from '../Ui/FakeTable.vue'
import Baptism from '../ServiceEditor/rites/Baptism.vue'
import Funeral from '../ServiceEditor/rites/Funeral.vue'
import Wedding from '../ServiceEditor/rites/Wedding.vue'
export default {
    name: 'CasesTab',
    components: { Baptism, Funeral, Wedding, FakeTable },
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
        funerals: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenRite[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Beerdigungen.
             */
            default: () => [],
        },
        funeralsCount: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
        weddings: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenRite[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Trauungen.
             */
            default: () => [],
        },
        weddingsCount: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
        baptisms: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenRite[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Taufen.
             */
            default: () => [],
        },
        baptismsCount: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: 0,
        },
    },
}
</script>

<style scoped></style>
