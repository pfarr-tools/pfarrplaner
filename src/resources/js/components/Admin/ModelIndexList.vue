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

/** @typedef {{ id: number | string, name?: string, label?: string, [key: string]: unknown }} ModelIndexRow */

export default {
    name: 'ModelIndexList',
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
        createRoute: {
            type: String,
            default: '',
        },
        modelLabel: {
            type: String,
            default: '',
        },
        editRouteName: {
            type: String,
            default: '',
        },
        deleteRouteName: {
            type: String,
            default: '',
        },
        labelBy: {
            type: String,
            default: '',
        },
    },
    methods: {
        /**
         * Löscht einen Eintrag nach Rückfrage.
         *
         * @param {ModelIndexRow} row Zu löschender Eintrag.
         * @param {number} _rowKey Index der Zeile in der Tabelle.
         * @returns {void}
         */
        deleteRecord(row, _rowKey) {
            if (!confirm('Willst du diesen Eintrag wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(route(this.deleteRouteName, { modelId: row.id }))
        },
        /**
         * Liefert die in der Tabelle angezeigte Beschriftung eines Eintrags.
         *
         * @param {ModelIndexRow} row Tabellenzeile.
         * @returns {unknown} Angezeigte Beschriftung.
         */
        rowLabel(row) {
            console.log(row, this.labelBy)
            if (undefined !== this.labelBy) {
                return row[this.labelBy] || row.label || row.name
            } else {
                return row.label || row.name
            }
        },
    },
}
</script>

<template>
    <div class="model-index-list">
        <div>
            <h3>
                {{ title }}
                <div style="float: right">
                    <NavButton
                        v-if="canCreate"
                        icon="plus"
                        type="success"
                        :href="createRoute"
                    >
                        {{ createLabel }}
                    </NavButton>
                </div>
            </h3>
        </div>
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
                                    <tr>
                                        <slot
                                            name="table-row-label-column"
                                            :row="row"
                                        >
                                            <td>{{ rowLabel(row) }}</td>
                                        </slot>
                                        <slot
                                            name="table-row-additional-columns"
                                            :row="row"
                                        />
                                        <td class="text-end">
                                            <inertia-link
                                                class="btn btn-sm btn-primary"
                                                title="Eintrag bearbeiten"
                                                :href="route(editRouteName, { modelId: row.id })"
                                            >
                                                <span class="mdi mdi-pencil" />
                                            </inertia-link>
                                            <slot
                                                name="table-row-action-buttons"
                                                :row="row"
                                            />
                                            <button
                                                class="btn btn-sm btn-danger ms-1"
                                                title="Eintrag löschen"
                                                @click="deleteRecord(row, rowIndex)"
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
    </div>
</template>

<style scoped></style>
