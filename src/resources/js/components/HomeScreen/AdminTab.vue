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
    <div class="admin-tab">
        <div
            class="btn-group"
            role="group"
            aria-label="Bereiche"
        >
            <inertia-link
                v-for="(module, moduleKey) in modules"
                :key="moduleKey"
                :href="module.url"
                class="btn btn-light"
            >
                <span
                    :class="module.icon"
                    class="me-1"
                />
                {{ module.text }}
            </inertia-link>
        </div>
        <hr class="my-3" />
        <Dataset
            v-slot="{ ds }"
            :ds-data="people"
            ds-sort-by="text"
            :ds-search-in="['name']"
        >
            <div
                class="row mb-3"
                :data-page-count="ds.dsPagecount"
            >
                <div class="col-md-6 mb-2 mb-md-0">
                    <DatasetSearch
                        ref="search"
                        ds-search-placeholder="Suchen..."
                        autofocus
                    />
                </div>
                <div class="col-md-5 text-end">
                    <DatasetShow class="float-right" />
                </div>
            </div>
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Benutzer</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row }">
                                    <tr v-if="row.isOfficialUser">
                                        <td>
                                            <span class="mdi mdi-account me-1" />
                                            {{ row.name }}
                                        </td>
                                        <td style="text-align: right">
                                            <inertia-link
                                                v-if="canEdit(row)"
                                                class="btn btn-sm btn-primary mt-md-2"
                                                :href="route('user.edit', { user: row.id })"
                                            >
                                                <span class="mdi mdi-pencil" />
                                            </inertia-link>
                                            <button
                                                v-if="canEdit(row)"
                                                type="button"
                                                class="btn btn-sm btn-light mt-md-2"
                                                @click="
                                                    $inertia.post(
                                                        route('user.switch', { user: row.id }),
                                                    )
                                                "
                                            >
                                                <span class="mdi mdi-account-switch" />
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </DatasetItem>
                        </table>
                    </div>
                </div>
            </div>
            <div
                class="d-flex flex-md-row flex-column justify-content-between align-items-center border-top pt-2"
            >
                <DatasetInfo class="mb-2 mb-md-0" />
                <DatasetPager />
            </div>
        </Dataset>
    </div>
</template>

<script>
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../components/Ui/dataset/DatasetInfo.vue'
import DatasetShow from '../../components/Ui/dataset/DatasetShow.vue'
import DatasetPager from '../../components/Ui/dataset/DatasetPager.vue'

export default {
    name: 'AdminTab',
    components: {
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    props: {
        modules: {
            /** @type {import('vue').PropType<Array<{ url: string, icon: string, text: string }>>} */
            type: Array,
            /**
             * Standardwert für die Liste der Admin-Module.
             */
            default: () => [],
        },
        people: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenUser[]>} */
            type: Array,
            /**
             * Standardwert für die Liste der Personen.
             */
            default: () => [],
        },
    },
    data() {
        const pageProps =
            /** @type {{ currentUser: { data: import('./homeScreenTypes').HomeScreenUser } }} */ (
                /** @type {unknown} */ (this.$page.props)
            )
        return {
            isAdmin: pageProps.currentUser.data.isAdmin,
            currentUser: pageProps.currentUser.data,
            selectedPerson: /** @type {import('./homeScreenTypes').HomeScreenId | null} */ (null),
        }
    },
    computed: {
        selectedUser() {
            if (!this.selectedPerson) return null
            return this.people.filter(
                (person) => String(person.id) === String(this.selectedPerson),
            )[0]
        },
    },
    methods: {
        /**
         * Prüft, ob ein Benutzer bearbeitet werden darf.
         *
         * @param {import('./homeScreenTypes').HomeScreenUser} user Zu prüfender Benutzer.
         * @returns {boolean} Bearbeitungsberechtigung.
         */
        canEdit(user) {
            if (user.isAdmin) {
                if (user.name === 'Admin') return this.currentUser.name === 'Admin'
                return !!this.currentUser.isAdmin
            }
            return (
                !!this.currentUser.isAdmin ||
                this.currentUser.isLocalAdmin ||
                this.hasPermission('benutzer-bearbeiten')
            )
        },
    },
}
</script>

<style scoped></style>
