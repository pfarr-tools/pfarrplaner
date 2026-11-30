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
    <admin-layout
        enable-control-sidebar="true"
        title="Liturgische Texte"
    >
        <template #navbar-left>
            <NavButton
                :href="route('admin.text.create')"
                type="success"
            >
                Neuen Text anlegen
            </NavButton>
        </template>
        <Dataset
            v-slot="{}"
            :ds-data="texts"
            ds-sort-by="title"
            :ds-search-in="['title', 'code', 'quelle']"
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
                                    <th>Titel</th>
                                    <th>Code</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row }">
                                    <tr>
                                        <td>
                                            <b>{{ row.title }}</b>
                                            <div class="text-muted text-small">
                                                {{ row.source }}
                                            </div>
                                        </td>
                                        <td>{{ row.agenda_code }}</td>
                                        <td class="text-end">
                                            <NavButton
                                                type="light"
                                                icon="mdi mdi-pencil"
                                                title="Text bearbeiten"
                                                force-icon
                                                force-no-text
                                                @click="editText(row)"
                                            />
                                            <NavButton
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Text löschen"
                                                force-icon
                                                force-no-text
                                                @click="deleteText(row)"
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

export default {
    components: {
        NavButton,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
    },
    props: {
        texts: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        return {
            selectedText: null,
            importMode: false,
            importText: '',
        }
    },
    methods: {
        /**
         * Öffnet den Editor für den gewählten Text.
         *
         * @param {import('./LiturgicalTextTypes').LiturgicalText & { id: number | string }} text Zu bearbeitender Text.
         * @returns {void}
         */
        editText(text) {
            this.$inertia.get(route('admin.text.edit', [text.id]))
        },
        /**
         * Löscht den gewählten Text nach Rückfrage.
         *
         * @param {import('./LiturgicalTextTypes').LiturgicalText & { id: number | string }} text Zu löschender Text.
         * @returns {void}
         */
        deleteText(text) {
            if (!confirm('Willst du diesen Text wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(route('admin.text.destroy', [text.id]))
        },
    },
}
</script>
<style scoped>
.text-small {
    font-size: 0.7em;
}
</style>
