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
    <admin-layout title="Lieder">
        <template #navbar-left>
            <NavButton
                type="success"
                icon="mdi mdi-plus"
                title="Lied hinzufügen"
                :href="route('admin.songs.create')"
            >
                Neues Lied
            </NavButton>
        </template>
        <Dataset
            v-slot="{ ds }"
            :ds-data="searchableSongs"
            ds-sort-by="title"
            :ds-search-in="['search_text']"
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
                                        <td class="text-small">
                                            <div
                                                v-for="songbook in row.songbooks || []"
                                                :key="songbook.code || songbook.name"
                                                :title="
                                                    songbook.name +
                                                    (songbook.pivot.reference
                                                        ? ', Nr. ' + songbook.pivot.reference
                                                        : '')
                                                "
                                            >
                                                <img
                                                    v-if="songbook.image"
                                                    alt=""
                                                    style="max-height: 1em"
                                                    :src="
                                                        route(
                                                            'image',
                                                            songbook.image.replace(
                                                                'attachments/',
                                                                '',
                                                            ),
                                                        )
                                                    "
                                                />
                                                {{ songbook.code }} {{ songbook.pivot.reference }}
                                                <span v-if="row.alt_eg">(EG {{ row.alt_eg }})</span>
                                            </div>
                                        </td>
                                        <td>{{ row.title }}</td>
                                        <td class="text-end">
                                            <NavButton
                                                class="btn-sm"
                                                type="light"
                                                icon="mdi mdi-music-note-eighth"
                                                title="Noten bearbeiten"
                                                force-icon
                                                force-no-text
                                                :href="route('liturgy.song.musiceditor', row.id)"
                                            />
                                            <NavButton
                                                class="btn-sm"
                                                type="primary"
                                                icon="mdi mdi-pencil"
                                                title="Lied bearbeiten"
                                                force-icon
                                                force-no-text
                                                :href="route('admin.song.edit', row.id)"
                                            />
                                            <NavButton
                                                class="btn-sm"
                                                type="danger"
                                                icon="mdi mdi-delete"
                                                title="Lied löschen"
                                                force-icon
                                                force-no-text
                                                @click="deleteSong(row)"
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
        songs: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    computed: {
        searchableSongs() {
            /** @type {Array<{ id: number | string, title?: string, alt_eg?: string, songbooks?: Array<{ code?: string, name?: string, pivot?: { reference?: string } }> }>} */
            const songs = this.songs || []
            return songs.map((song) => {
                /** Gesangbuchverweise des Liedes als Suchtext. */
                const songbookReferences = (song.songbooks || [])
                    .map((songbook) => {
                        return [
                            songbook.code || '',
                            songbook.pivot?.reference || '',
                            songbook.name || '',
                        ]
                            .join(' ')
                            .trim()
                    })
                    .join(' ')

                return {
                    ...song,
                    search_text: [
                        song.title || '',
                        songbookReferences,
                        song.alt_eg ? `EG ${song.alt_eg}` : '',
                    ]
                        .join(' ')
                        .trim(),
                }
            })
        },
    },
    methods: {
        /**
         * Löscht das gewählte Lied nach Rückfrage.
         *
         * @param {{ id: number | string }} song Zu löschendes Lied.
         * @returns {void}
         */
        deleteSong(song) {
            if (!confirm('Willst du wirklich das komplette Lied löschen?')) return
            this.$inertia.delete(route('admin.song.destroy', [song.id]))
        },
    },
}
</script>

<style scoped></style>
