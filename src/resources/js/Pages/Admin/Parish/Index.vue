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
    <admin-layout title="Pfarrämter">
        <template v-slot:navbar-left>
            <nav-button
                type="success"
                icon="mdi mdi-plus"
                title="Pfarramt hinzufügen"
                @click="addParish"
            >
                Neues Pfarramt
            </nav-button>
        </template>
        <dataset
            v-slot="{ ds }"
            :ds-data="parishes"
            ds-sort-by="title"
            :ds-search-in="['name', 'owning_city']"
            :ds-search-as="{
                owning_city: searchAsCity,
            }"
        >
            <dataset-search
                ds-search-placeholder="Suchen..."
                ref="search"
                autofocus
            />
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Pfarramt</th>
                                    <th>Kirchengemeinde</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <dataset-item tag="tbody">
                                <template #default="{ row, rowIndex }">
                                    <tr>
                                        <td>
                                            {{ row.name }}
                                        </td>
                                        <td>
                                            {{ row.owning_city.name }}
                                        </td>
                                        <td class="text-end">
                                            <nav-button
                                                type="light"
                                                icon="mdi mdi-pencil"
                                                title="Pfarramt bearbeiten"
                                                @click="editParish(row)"
                                                force-icon
                                                force-no-text
                                            />
                                            <nav-button
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Pfarramt löschen"
                                                @click="deleteParish(row)"
                                                force-icon
                                                force-no-text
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
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

export default {
    name: 'Index',
    props: ['parishes'],
    components: {
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    data() {
        return {}
    },
    methods: {
        addParish() {
            this.$inertia.get(route('parish.create'))
        },
        /**
         * Öffnet den Editor für das gewählte Pfarramt.
         *
         * @param {import('./ParishTypes').ParishListItem} parish Zu bearbeitendes Pfarramt.
         * @returns {void}
         */
        editParish(parish) {
            this.$inertia.get(route('parish.edit', [parish.id]))
        },
        /**
         * Löscht das gewählte Pfarramt nach Rückfrage.
         *
         * @param {import('./ParishTypes').ParishListItem} parish Zu löschendes Pfarramt.
         * @returns {void}
         */
        deleteParish(parish) {
            if (!confirm('Willst du dieses Pfarramt wirklich löschen?')) return
            this.$inertia.delete(route('parish.destroy', [parish.id]))
        },
        /**
         * Sucht Pfarrämter anhand des Namens ihrer Kirchengemeinde.
         *
         * @param {string} value Aktueller Zellwert.
         * @param {string} searchString Suchbegriff.
         * @param {{ owning_city: { name: string } | null }} rowData Datensatz der Tabelle.
         * @returns {boolean} Ob der Datensatz zum Suchbegriff passt.
         */
        searchAsCity(value, searchString, rowData) {
            return (rowData.owning_city?.name || '').toLowerCase().includes(searchString)
        },
    },
}
</script>

<style scoped></style>
