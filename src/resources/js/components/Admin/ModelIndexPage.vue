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

<script>
import NavButton from '../Ui/buttons/NavButton.vue'
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../Ui/dataset/DatasetPager.vue'
import DatasetShow from '../Ui/dataset/DatasetShow.vue'

/** @typedef {{ canDelete?: boolean, canEdit?: boolean, deleteRoute?: string, editRoute?: string, [key: string]: unknown }} ModelIndexPageRow */

export default {
    name: 'ModelIndexPage',
    components: {
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
        DatasetShow,
    },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        records: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        canCreate: {
            type: Boolean,
            default: false,
        },
        createLabel: {
            type: String,
            default: '',
        },
        createRouteName: {
            type: String,
            default: '',
        },
        modelLabel: {
            type: String,
            default: '',
        },
    },
    methods: {
        /**
         * Löscht einen Eintrag nach Rückfrage, sofern eine Löschroute vorliegt.
         *
         * @param {ModelIndexPageRow} row Zu löschender Eintrag.
         * @returns {void}
         */
        deleteRecord(row) {
            if (!row.canDelete) return
            if (!row.deleteRoute) return
            if (!confirm('Willst du diesen Eintrag wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(row.deleteRoute)
        },
    },
}
</script>

<template>
    <admin-layout :title="title">
        <template #navbar-left>
            <NavButton
                v-if="canCreate"
                type="success"
                icon="mdi mdi-plus"
                :title="createLabel + ' hinzufügen'"
                :href="route(createRouteName)"
            >
                {{ createLabel }}
            </NavButton>
        </template>
        <Dataset
            v-slot="{ ds }"
            :ds-data="records"
            ds-sort-by="name"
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
                                    <slot name="table-header-label-column">
                                        <th>{{ modelLabel }}</th>
                                    </slot>
                                    <slot name="table-header-additional-columns" />
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row, rowIndex }">
                                    <tr :key="rowIndex">
                                        <slot
                                            name="table-row-label-column"
                                            :row="row"
                                        >
                                            <td>{{ row.label }}</td>
                                        </slot>
                                        <slot
                                            name="table-row-additional-columns"
                                            :row="row"
                                        />
                                        <td class="text-end">
                                            <inertia-link
                                                v-if="row.editRoute && row.canEdit"
                                                class="btn btn-sm btn-primary"
                                                title="Eintrag bearbeiten"
                                                :href="row.editRoute"
                                            >
                                                <span class="mdi mdi-pencil" />
                                            </inertia-link>
                                            <slot
                                                name="table-row-action-buttons"
                                                :row="row"
                                            />
                                            <button
                                                v-if="row.deleteRoute && row.canDelete"
                                                class="btn btn-sm btn-danger ms-1"
                                                title="Eintrag löschen"
                                                @click="deleteRecord(row)"
                                            >
                                                <span class="mdi mdi-delete" />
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
    </admin-layout>
</template>

<style scoped></style>
