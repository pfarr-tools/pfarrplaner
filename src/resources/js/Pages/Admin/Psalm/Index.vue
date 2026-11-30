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
    <admin-layout title="Psalmen">
        <template #navbar-left>
            <NavButton
                type="success"
                icon="mdi mdi-plus"
                title="Psalm hinzufügen"
                :href="route('admin.psalms.create')"
            >
                Neuer Psalm
            </NavButton>
        </template>
        <Dataset
            v-slot="{ ds }"
            :ds-data="myPsalms"
            ds-sort-by="title"
            :ds-search-in="['title']"
            :ds-search-as="{
                title: searchFullTitle,
            }"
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
                                    <th>Referenz</th>
                                    <th>Titel</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row }">
                                    <tr>
                                        <td>
                                            {{
                                                String(
                                                    (row.songbook_abbreviation ||
                                                        row.songbook ||
                                                        '') +
                                                        ' ' +
                                                        (row.reference || ''),
                                                ).trim()
                                            }}
                                        </td>
                                        <td>{{ row.title }}</td>
                                        <td class="text-end">
                                            <NavButton
                                                class="btn-sm"
                                                type="primary"
                                                icon="mdi mdi-pencil"
                                                title="Psalm bearbeiten"
                                                force-icon
                                                force-no-text
                                                :href="route('admin.psalm.edit', row.id)"
                                            />
                                            <NavButton
                                                class="btn-sm"
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Psalm löschen"
                                                force-icon
                                                force-no-text
                                                @click="deletePsalm(row)"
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
import DatasetShow from '../../../components/Ui/dataset/DatasetShow.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

export default {
    name: 'Index',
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
        psalms: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
    },
    data() {
        return {
            myPsalms: this.psalms,
        }
    },
    methods: {
        /**
         * Löscht den gewählten Psalm nach Rückfrage.
         *
         * @param {{ id: number | string }} psalm Zu löschender Psalm.
         * @returns {void}
         */
        deletePsalm(psalm) {
            if (!confirm('Willst du wirklich den kompletten Psalm löschen?')) return
            this.$inertia.delete(route('admin.psalm.destroy', [psalm.id]))
        },
        /**
         * Sucht Psalmen anhand von Gesangbuch, Referenz und Titel.
         *
         * @param {string} value Aktueller Zellwert.
         * @param {string} searchString Suchbegriff.
         * @param {{ songbook_abbreviation?: string, songbook?: string, reference?: string, title?: string }} rowData Datensatz der Tabelle.
         * @returns {boolean} Ob der Datensatz zum Suchbegriff passt.
         */
        searchFullTitle(value, searchString, rowData) {
            return String(
                (rowData.songbook_abbreviation || rowData.songbook || '') +
                    ' ' +
                    (rowData.reference || '') +
                    ' ' +
                    (rowData.title || ''),
            )
                .trim()
                .toLowerCase()
                .includes(searchString.toLowerCase())
        },
    },
}
</script>

<style scoped></style>
