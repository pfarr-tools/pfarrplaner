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
    <admin-layout title="Benutzerverwaltung">
        <template #navbar-left>
            <nav-button
                v-if="canCreate"
                type="success"
                icon="mdi mdi-account-plus"
                title="Neue Person anlegen"
                @click="createUser"
                >Person hinzufügen</nav-button
            >
            <nav-button
                v-if="isSuperAdmin"
                type="warning"
                icon="mdi mdi-account-multiple-check"
                title="Doppelte Personeneinträge finden"
                class="ms-1"
                @click="findDuplicates"
                >Duplikate finden</nav-button
            >
        </template>
        <dataset
            v-slot="{ ds }"
            :ds-data="users"
            ds-sort-by="sortName"
            :ds-filter-fields="filterFields"
            :ds-search-in="['name', 'first_name', 'last_name', 'email']"
        >
            <div
                class="row mb-3"
                :data-page-count="ds.dsPagecount"
            >
                <div class="col-md-6 mb-2 mb-md-0">
                    <dataset-search
                        ds-search-placeholder="Suchen..."
                        ref="search"
                        autofocus
                    />
                </div>
                <div class="col-md-1 mb-2 mb-md-0">
                    <template
                        v-for="checkbox in checkboxes"
                        :key="checkbox.name"
                    >
                        <label
                            v-if="checkbox.condition"
                            class="mt-1"
                            :title="checkbox.title"
                        >
                            <input
                                type="checkbox"
                                v-model="checkbox.value"
                                :title="checkbox.title"
                            />
                            <span
                                v-if="checkbox.icon"
                                :class="checkbox.icon"
                            ></span>
                            <span v-if="checkbox.label">{{ checkbox.label }}</span>
                        </label>
                    </template>
                </div>
                <div class="col-md-5 text-end">
                    <dataset-show class="float-right" />
                </div>
            </div>
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Kirchengemeinde(n)</th>
                                    <th>E-Mailadresse</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <dataset-item tag="tbody">
                                <template #default="{ row, rowIndex }">
                                    <tr>
                                        <td>
                                            <div>
                                                <span
                                                    :class="
                                                        row.isOfficialUser
                                                            ? 'mdi mdi-account-check'
                                                            : 'mdi mdi-account-question-outline'
                                                    "
                                                ></span>
                                                <span v-if="row.last_name && row.first_name">
                                                    <b>{{ row.last_name }}</b
                                                    >, {{ row.first_name }}
                                                </span>
                                                <span v-else>{{ row.name }}</span>
                                            </div>
                                            <span
                                                class="badge bg-secondary"
                                                v-for="city in row.home_cities"
                                                >{{ city.name }}</span
                                            >
                                        </td>
                                        <td>
                                            <cities-with-access :user="row" />
                                        </td>
                                        <td>
                                            <div>{{ row.email }}</div>
                                            <role-badge
                                                v-for="role in row.roles"
                                                :role="role"
                                                :key="role.name"
                                            />
                                        </td>
                                        <td class="text-end">
                                            <nav-button
                                                type="primary"
                                                icon="mdi mdi-account-edit"
                                                title="Person bearbeiten"
                                                class="btn-sm"
                                                v-if="canEdit(row)"
                                                force-icon
                                                force-no-text
                                                @click="editUser(row)"
                                            />
                                            <nav-button
                                                type="light"
                                                icon="mdi mdi-call-merge"
                                                title="Personen zusammenführen"
                                                class="btn-sm"
                                                v-if="canEdit(row)"
                                                force-icon
                                                force-no-text
                                                @click="mergeUser(row)"
                                            />
                                            <nav-button
                                                type="light"
                                                icon="mdi mdi-account-switch"
                                                title="Als diese Person anmelden"
                                                v-if="
                                                    isAdmin &&
                                                    currentUser.id != row.id &&
                                                    row.isOfficialUser
                                                "
                                                class="btn-sm"
                                                force-icon
                                                force-no-text
                                                @click="loginAsUser(row)"
                                            />
                                            <nav-button
                                                type="danger"
                                                icon="mdi mdi-account-remove"
                                                title="Person löschen"
                                                class="btn-sm"
                                                v-if="canEdit(row)"
                                                force-icon
                                                force-no-text
                                                @click="deleteUser(row)"
                                            />
                                        </td>
                                    </tr>
                                </template>
                            </dataset-item>
                        </table>
                    </div>
                </div>
            </div>
            <div
                class="d-flex flex-md-row flex-column justify-content-between align-items-center border-top pt-2"
            >
                <dataset-info class="mb-2 mb-md-0" />
                <dataset-pager />
            </div>
        </dataset>
    </admin-layout>
</template>

<script>
import Card from '../../../components/Ui/cards/card.vue'
import CardBody from '../../../components/Ui/cards/cardBody.vue'
import FakeTable from '../../../components/Ui/FakeTable.vue'
import CardHeader from '../../../components/Ui/cards/cardHeader.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import PersonName from '../../../components/Ui/elements/Person/PersonName.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import axios from 'axios'

/**
 * Prüft eine Berechtigung über das global registrierte LaravelPermission-Plugin.
 *
 * @param {unknown} context Komponenteninstanz oder globales Vue-Objekt.
 * @param {string} permission Berechtigungskennung.
 * @returns {boolean} Ob die Berechtigung vorliegt.
 */
function hasGlobalPermission(context, permission) {
    const plugin = /** @type {{ hasPermission: (name: string) => boolean }} */ (context)
    return plugin.hasPermission(permission)
}
import CitiesWithAccess from '../../../components/Ui/elements/Person/CitiesWithAccess.vue'
import RoleBadge from '../../../components/Ui/elements/Person/RoleBadge.vue'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'

export default {
    name: 'Index',
    props: ['users', 'canCreate'],
    components: {
        RoleBadge,
        CitiesWithAccess,
        NavButton,
        PersonName,
        FormInput,
        CardHeader,
        FakeTable,
        CardBody,
        Card,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    data() {
        const pageProps =
            /** @type {{ currentUser: { data: { id: number, name: string, isAdmin: boolean, isSuperAdmin: boolean, isLocalAdmin: boolean } }, settings: { userIndexFilterOfficialOnly?: number } }} */ (
                /** @type {unknown} */ (this.$page.props)
            )
        return {
            filter: '',
            isAdmin: pageProps.currentUser.data.isAdmin,
            isSuperAdmin: pageProps.currentUser.data.isSuperAdmin,
            currentUser: pageProps.currentUser.data,
            checkboxes: [
                {
                    name: 'isOfficialUser',
                    title: 'Nur Benutzerkonten anzeigen (Personen ohne Login-Konto ausblenden)',
                    icon: 'mdi mdi-account-check',
                    label: 'nur Benutzerkonten',
                    value: !!(pageProps.settings.userIndexFilterOfficialOnly ?? 1),
                    condition:
                        pageProps.currentUser.data.isLocalAdmin ||
                        pageProps.currentUser.data.isAdmin ||
                        hasGlobalPermission(this, 'benutzer-beabeiten'),
                },
            ],
        }
    },
    computed: {
        filterFields() {
            if (this.checkboxes.every((i) => i.value === false)) {
                return {}
            }
            return this.checkboxes.reduce((acc, curr) => {
                return { ...acc, ...{ [curr.name]: curr.value === false ? '' : curr.value } }
            }, {})
        },
    },
    watch: {
        checkboxes: {
            deep: true,
            /**
             * @param {Array<{ name: string, value: boolean }>} checkboxes Filteroptionen.
             * @returns {void}
             */
            handler(checkboxes) {
                const cb = checkboxes.find((c) => c.name === 'isOfficialUser')
                if (cb) {
                    axios.post(
                        route('setting.set', {
                            user: this.currentUser.id,
                            key: 'userIndexFilterOfficialOnly',
                        }),
                        { value: cb.value ? 1 : 0 },
                    )
                }
            },
        },
    },
    methods: {
        /**
         * Prüft, ob das angegebene Benutzerkonto bearbeitet werden darf.
         *
         * @param {{ id: number | string, name: string, isAdmin?: boolean }} user Zu prüfendes Benutzerkonto.
         * @returns {boolean} Ob das Konto bearbeitet werden darf.
         */
        canEdit(user) {
            if (user.isAdmin) {
                if (user.name == 'Admin') return this.currentUser.name == 'Admin'
                return this.currentUser.isAdmin
            }
            return (
                this.currentUser.isAdmin ||
                this.currentUser.isLocalAdmin ||
                hasGlobalPermission(this, 'benutzer-bearbeiten')
            )
        },
        createUser() {
            this.$inertia.get(route('user.create'))
        },
        /**
         * Öffnet den Editor für das gewählte Benutzerkonto.
         *
         * @param {{ id: number | string, name: string }} user Zu bearbeitendes Benutzerkonto.
         * @returns {void}
         */
        editUser(user) {
            this.$inertia.get(route('user.edit', [user.id]))
        },
        /**
         * Löscht das gewählte Benutzerkonto nach Rückfrage.
         *
         * @param {{ id: number | string, name: string }} user Zu löschendes Benutzerkonto.
         * @returns {void}
         */
        deleteUser(user) {
            if (
                confirm(
                    'Möchtest du ' + user.name + ' wirklich endgültig und unwiderruflich löschen?',
                )
            ) {
                this.$inertia.delete(route('user.destroy', [user.id]))
            }
        },
        /**
         * Wechselt in die Ansicht des gewählten Benutzerkontos.
         *
         * @param {{ id: number | string, name: string }} user Zu übernehmendes Benutzerkonto.
         * @returns {void}
         */
        loginAsUser(user) {
            this.$inertia.post(route('user.switch', [user.id]))
        },
        /**
         * Öffnet den Assistenten zum Zusammenführen von Benutzerkonten.
         *
         * @param {{ id: number | string, name: string }} user Zu zusammenführendes Benutzerkonto.
         * @returns {void}
         */
        mergeUser(user) {
            window.location.href = route('user.join', [user.id])
        },
        findDuplicates() {
            this.$inertia.get(route('users.duplicates'))
        },
    },
}
</script>

<style scoped>
.row.even {
    background-color: #ececec;
}

.badge {
    margin-right: 1px;
}

.mdi.mdi-account-question-outline {
    color: darkgray;
}
</style>
