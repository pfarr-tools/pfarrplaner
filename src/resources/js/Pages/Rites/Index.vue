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
    <admin-layout title="Kasualien">
        <template #navbar-left>
            <a
                class="btn btn-primary"
                :href="route('calendar')"
                ><span class="mdi mdi-calendar" />
                <span class="d-none d-md-inline">Zum Kalender</span></a
            >&nbsp;
            <inertia-link
                v-if="config['wizardButtons'] == '1'"
                class="btn btn-light"
                :href="route('baptisms.create')"
            >
                <span class="mdi mdi-water" />
                <span class="d-none d-md-inline">Taufe anlegen...</span> </inertia-link
            >&nbsp;
            <inertia-link
                v-if="config['wizardButtons'] == '1'"
                class="btn btn-light"
                :href="route('funerals.wizard')"
            >
                <span class="mdi mdi-grave-stone" />
                <span class="d-none d-md-inline">Beerdigung anlegen...</span> </inertia-link
            >&nbsp;
            <a
                v-if="config['wizardButtons'] == '1'"
                class="btn btn-light"
                :href="route('weddings.wizard')"
                ><span class="mdi mdi-ring" />
                <span class="d-none d-md-inline">Trauung anlegen...</span></a
            >&nbsp;
        </template>
        <div
            v-if="!searching"
            class="mb-3"
        >
            <FormInput
                v-model="query"
                label="Nach Namen suchen"
                placeholder="Name"
                autofocus
                @keyup.enter="doSearch(query)"
            />
            <NavButton
                icon="mdi mdi-magnify"
                title="Suchen"
                type="primary"
                :force-icon="true"
                @click="doSearch(query)"
            >
                Suchen
            </NavButton>
        </div>
        <div
            v-if="searching"
            class="text-small text-muted"
        >
            <span class="mdi mdi-spin mdi-loading" /> Suche nach "{{ query }}" läuft... Das kann
            etwas länger dauern, weil die Daten nur verschlüsselt vorliegen.
        </div>
        <div v-else>
            <div
                v-if="
                    results.baptisms.length > 0 ||
                    results.funerals.length > 0 ||
                    results.weddings.length > 0
                "
            >
                <hr />
                <h2>Suchergebnisse</h2>
                <div v-if="results.funerals.length > 0">
                    <h3>Beerdigungen</h3>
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
                            v-for="(funeral, funeralIndex) in results.funerals"
                            :key="funeral.id"
                            :funeral="funeral"
                            :show-service="true"
                            :show-pastor="true"
                            class="mb-3 p-1"
                            :class="{ 'stripe-odd': funeralIndex % 2 == 0 }"
                        />
                    </FakeTable>
                </div>
                <div v-if="results.baptisms.length > 0">
                    <h3>Taufen</h3>
                    <FakeTable
                        :columns="[2, 2, 4, 3, 1]"
                        collapsed-header="Taufen"
                        :headers="[
                            'Gottesdienst',
                            'Täufling',
                            'Informationen zur Taufe',
                            'Dokumente',
                            '',
                        ]"
                    >
                        <Baptism
                            v-for="(baptism, baptismIndex) in results.baptisms"
                            :key="baptism.id"
                            :baptism="baptism"
                            :show-service="true"
                            :show-pastor="true"
                            class="mb-3 p-1"
                            :class="{ 'stripe-odd': baptismIndex % 2 == 0 }"
                        />
                    </FakeTable>
                </div>
                <div v-if="results.weddings.length > 0">
                    <h3>Trauungen</h3>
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
                            v-for="(wedding, weddingIndex) in results.weddings"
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
            <div v-else>Es wurden keine Ergebnisse gefunden.</div>
        </div>
    </admin-layout>
</template>

<script>
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FakeTable from '../../components/Ui/FakeTable.vue'
import Baptism from '../../components/ServiceEditor/rites/Baptism.vue'
import Wedding from '../../components/ServiceEditor/rites/Wedding.vue'
import Funeral from '../../components/ServiceEditor/rites/Funeral.vue'
import NavButton from '../../components/Ui/buttons/NavButton.vue'

export default {
    name: 'Index',
    components: { NavButton, Funeral, Wedding, Baptism, FakeTable, FormInput },
    props: {
        config: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            apiToken: pageProps.currentUser.data.api_token,
            component: this,
            query: '',
            searching: false,
            results: {
                baptisms: [],
                funerals: [],
                weddings: [],
            },
        }
    },
    methods: {
        /**
         * Sucht Gottesdienste, Taufen, Trauungen und Beerdigungen.
         *
         * @param {string} query Suchbegriff.
         * @returns {void}
         */
        doSearch(query) {
            if (query.trim() === '') {
                this.results = {
                    baptisms: [],
                    funerals: [],
                    weddings: [],
                }
                return
            }
            this.searching = true
            const api = /** @type {import('../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            api.get(route('api.rites.query', { query: query })).then((response) => {
                this.searching = false
                this.results = response.data
            })
        },
    },
}
</script>

<style scoped></style>
