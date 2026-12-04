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
    <admin-layout title="Kirchen und Gottesdienstorte">
        <template #navbar-left>
            <a
                class="btn btn-success"
                :href="route('location.create')"
            >
                <span class="d-inline d-md-none mdi mdi-plus" />
                <span class="d-none d-md-inline">Neuen Ort hinzufügen</span>
            </a>
        </template>
        <Dataset
            :ds-data="locations"
            ds-sort-by="name"
            :ds-search-in="['name', 'city']"
            :ds-search-as="{
                city: searchAsCity,
            }"
        >
            <DatasetSearch
                ref="search"
                ds-search-placeholder="Suchen..."
                autofocus
            />
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Kirche / Gottesdienstort</th>
                                    <th>Kirchengemeinde</th>
                                    <th>Gottesdienst um</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row }">
                                    <tr>
                                        <td>{{ row.name }}</td>
                                        <td>{{ row.city.name }}</td>
                                        <td>
                                            {{
                                                row.default_time
                                                    ? row.default_time.substr(0, 5) + ' Uhr'
                                                    : ''
                                            }}
                                        </td>
                                        <td class="text-end">
                                            <NavButton
                                                type="light"
                                                icon="mdi mdi-pencil"
                                                title="Ort bearbeiten"
                                                force-icon
                                                force-no-text
                                                @click="editLocation(row)"
                                            />
                                            <NavButton
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Ort löschen"
                                                force-icon
                                                force-no-text
                                                @click="deleteLocation(row)"
                                            />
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
    </admin-layout>
</template>

<script>
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'Index',
    components: {
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
    },
    props: {
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    methods: {
        /**
         * Sucht Orte anhand des Namens ihrer Kirchengemeinde.
         *
         * @param {string} value Aktueller Zellwert.
         * @param {string} searchString Suchbegriff.
         * @param {{ city: { name: string } | null }} rowData Datensatz der Tabelle.
         * @returns {boolean} Ob der Datensatz zum Suchbegriff passt.
         */
        searchAsCity(value, searchString, rowData) {
            return (rowData.city?.name || '').toLowerCase().includes(searchString)
        },
        /**
         * Öffnet den Editor für den gewählten Ort.
         *
         * @param {{ id: number | string }} location Zu bearbeitender Ort.
         * @returns {void}
         */
        editLocation(location) {
            this.$inertia.get(route('location.edit', [location.id]))
        },
        /**
         * Löscht den gewählten Ort nach Rückfrage.
         *
         * @param {{ id: number | string }} location Zu löschender Ort.
         * @returns {void}
         */
        deleteLocation(location) {
            if (confirm('Willst du diesen Ort wirklich löschen?'))
                this.$inertia.delete(route('location.destroy', [location.id]))
        },
    },
}
</script>

<style scoped></style>
