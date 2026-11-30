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
    <div class="weddings-tab">
        <h2>{{ title }}</h2>
        <div
            v-if="!count"
            class="alert alert-info"
        >
            <span v-if="config.mine || false">Zur Zeit hast du keine Trauungen geplant.</span>
            <span v-else>Zur Zeit sind keine Trauungen geplant.</span>
        </div>
        <div v-else>
            <FakeTable
                :columns="[2, 2, 4, 3, 1]"
                collapsed-header="Trauungen"
                :headers="[
                    'Gottesdienst',
                    'Hochzeitspaar',
                    'Informationen zur Trauung',
                    'Dokumente',
                    '',
                ]"
            >
                <Wedding
                    v-for="(wedding, weddingIndex) in weddings"
                    :key="wedding.id"
                    :wedding="wedding"
                    :show-service="true"
                    :show-pastor="true"
                    class="mb-3 p-1"
                    :class="{ 'stripe-odd': weddingIndex % 2 == 0 }"
                />
            </FakeTable>
        </div>
    </div>
</template>

<script>
import Wedding from '../ServiceEditor/rites/Wedding.vue'
import FakeTable from '../Ui/FakeTable.vue'
export default {
    name: 'WeddingsTab',
    components: { FakeTable, Wedding },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        description: {
            type: String,
            default: '',
        },
        user: {
            type: Object,
            default: null,
        },
        config: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenTabConfig>} */
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Objekt.
             */
            default: () => ({}),
        },
        weddings: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenRite[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        count: {
            type: Number,
            default: null,
        },
    },
}
</script>

<style scoped></style>
