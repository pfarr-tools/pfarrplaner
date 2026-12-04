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
        title="Gottesdienstvorlagen bearbeiten"
    >
        <template #navbar-left>
            <NavButton
                type="success"
                icon="mdi mdi-plus"
                @click="createTemplate"
            >
                Neue Vorlage anlegen
            </NavButton>
        </template>
        <Dataset
            :ds-data="templates"
            ds-sort-by="title"
            :ds-search-in="['title', 'special_location', 'internal_remarks', 'description']"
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
                                    <th>Vorlage</th>
                                    <th />
                                </tr>
                            </thead>
                            <DatasetItem tag="tbody">
                                <template #default="{ row }">
                                    <tr>
                                        <td style="width: 80%">
                                            <div class="fw-bold">
                                                {{ row.title }}
                                            </div>
                                            <div class="mb-2">
                                                {{ row.description }}
                                            </div>
                                            <div
                                                v-if="row.internal_remarks"
                                                class="text-muted text-small"
                                            >
                                                Quelle: {{ row.internal_remarks }}
                                            </div>
                                        </td>
                                        <td
                                            style="width: 20%"
                                            class="text-end"
                                        >
                                            <NavButton
                                                type="light"
                                                icon="mdi mdi-pencil"
                                                title="Vorlage bearbeiten"
                                                force-icon
                                                force-no-text
                                                @click="editTemplate(row)"
                                            />
                                            <NavButton
                                                type="light"
                                                icon="mdi mdi-content-copy"
                                                title="Vorlage duplizieren"
                                                force-icon
                                                force-no-text
                                                @click="duplicateTemplate(row)"
                                            />
                                            <NavButton
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Vorlage löschen"
                                                force-icon
                                                force-no-text
                                                @click="deleteTemplate(row)"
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
 * @typedef {Object} LiturgyTemplate
 * @property {number} id Nummer der Vorlage.
 * @property {string} [slug] URL-Slug der Vorlage.
 * @property {string} [title] Titel der Vorlage.
 */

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
        templates: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
    },
    data() {
        return {
            blockIndex: null,
            itemIndex: null,
            element: null,
        }
    },
    methods: {
        createTemplate() {
            this.$inertia.get(route('template.create'))
        },
        /**
         * Öffnet den Editor für die ausgewählte Gottesdienstvorlage.
         *
         * @param {LiturgyTemplate} template Zu bearbeitende Vorlage.
         * @returns {void}
         */
        editTemplate(template) {
            this.$inertia.get(route('liturgy.editor', [template.slug]))
        },
        /**
         * Dupliziert die ausgewählte Gottesdienstvorlage.
         *
         * @param {LiturgyTemplate} template Zu duplizierende Vorlage.
         * @returns {void}
         */
        duplicateTemplate(template) {
            this.$inertia.post(route('template.duplicate', [template.id]))
        },
        /**
         * Löscht die ausgewählte Gottesdienstvorlage nach Rückfrage.
         *
         * @param {LiturgyTemplate} template Zu löschende Vorlage.
         * @returns {void}
         */
        deleteTemplate(template) {
            if (!confirm('Willst du diese Vorlage wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(route('template.destroy', [template.id]))
        },
    },
}
</script>
<style scoped>
.text-small {
    font-size: 0.7em;
}
</style>
