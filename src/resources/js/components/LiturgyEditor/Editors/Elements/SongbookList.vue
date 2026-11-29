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
    <div class="songbook-list">
        <label>Steht in folgenden Liederbüchern:</label>
        <table
            :key="mySongbooks.length"
            class="table table-striped table-hover"
        >
            <tbody>
                <tr
                    v-for="(songbook, songbookIndex) in mySongbooks"
                    :key="`${songbook.id || songbook.pivot?.id || `songbook-${songbookIndex}`}-${editing === songbookIndex ? 'editing' : 'view'}`"
                >
                    <td
                        v-if="editing == songbookIndex"
                        colspan="2"
                    >
                        <SongbookSelect
                            :songbooks="allSongbooks"
                            :model-value="mySongbooks[songbookIndex]"
                            :pivot="songbook.pivot"
                            @update:model-value="updateSongbook(songbookIndex, $event)"
                        />
                    </td>
                    <td v-if="editing != songbookIndex">
                        {{ songbook.code }}
                    </td>
                    <td v-if="editing != songbookIndex">
                        {{ songbook.name }}
                    </td>
                    <td v-if="editing != songbookIndex">
                        <div
                            v-if="songbook.pivot.color"
                            class="color"
                            :style="
                                songbook.pivot.color
                                    ? 'background-color: ' + songbook.pivot.color
                                    : ''
                            "
                            :title="songbook.color || ''"
                        />
                    </td>
                    <td>
                        <div v-if="editing == songbookIndex">
                            <FormInput v-model="songbook.pivot.reference" />
                        </div>
                        <div v-else>
                            {{ songbook.pivot.reference || '' }}
                        </div>
                    </td>
                    <td v-if="editing == songbookIndex">
                        <FormSelectize
                            v-model="songbook.pivot.color"
                            :options="colors"
                        />
                    </td>
                    <td class="text-end">
                        <NavButton
                            v-if="editing != songbookIndex"
                            icon="mdi mdi-pencil"
                            title="Eintrag bearbeiten"
                            class="btn-sm"
                            force-no-text
                            force-icon
                            @click="editEntry(songbookIndex)"
                        />
                        <NavButton
                            v-if="editing != songbookIndex"
                            icon="mdi mdi-delete"
                            title="Eintrag löschen"
                            class="btn-sm"
                            type="danger"
                            force-no-text
                            force-icon
                            @click="deleteEntry(songbookIndex)"
                        />
                        <NavButton
                            v-if="allowSplit && editing != songbookIndex && mySongbooks.length > 1"
                            icon="mdi mdi-call-split"
                            title="Eintrag zu neuem Lied umwandeln"
                            class="btn-sm"
                            force-no-text
                            force-icon
                            @click="splitOffEntry(songbook)"
                        />
                        <NavButton
                            v-if="editing == songbookIndex"
                            icon="mdi mdi-check"
                            class="btn-sm"
                            type="success"
                            title="Bestätigen"
                            force-no-text
                            force-icon
                            @click="confirmEdit"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
        <hr />
        <NavButton
            icon="mdi mdi-plus"
            title="Eintrag hinzufügen"
            class="btn-sm"
            @click="addEntry"
        >
            Eintrag hinzufügen
        </NavButton>
    </div>
</template>

<script>
import NavButton from '../../../Ui/buttons/NavButton.vue'
import FormInput from '../../../Ui/forms/FormInput.vue'
import SongbookSelect from './SongbookSelect.vue'
import FormSelectize from '../../../Ui/forms/FormSelectize.vue'
import { typedApi } from '../../Types/ApiClient.js'
export default {
    name: 'SongbookList',
    components: { FormSelectize, SongbookSelect, FormInput, NavButton },
    props: {
        modelValue: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').EditableSongbook[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Gesangbuchliste.
             */
            default: () => [],
        },
        allowSplit: {
            type: Boolean,
            default: false,
        },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            editing: -1,
            mySongbooks:
                /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook[]} */ ([
                    ...(this.modelValue || []),
                ]),
            allSongbooks:
                /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook[]} */ ([]),
            colors: /** @type {string[]} */ ([]),
        }
    },
    watch: {
        modelValue: {
            deep: true,
            handler(val) {
                if (this.editing === -1) {
                    this.mySongbooks = [...val]
                }
            },
        },
    },
    /**
     * Lädt die verfügbaren Gesangbücher und Farben.
     *
     * @returns {void}
     */
    created() {
        typedApi(this.$api)()
            .get(route('api.songbooks.index'))
            .then((result) => {
                this.allSongbooks =
                    /** @type {import('../../Types/LiturgyEditorTypes').EditableSongbook[]} */ (
                        result.data
                    )
            })
        typedApi(this.$api)()
            .get(route('api.songbooks.colors'))
            .then((result) => {
                this.colors = /** @type {string[]} */ (result.data)
            })
    },
    methods: {
        /**
         * Schaltet den Bearbeitungsmodus für einen Eintrag um.
         *
         * @param {number} songbookIndex Index des Eintrags.
         * @returns {void}
         */
        editEntry(songbookIndex) {
            this.editing = songbookIndex
        },
        /**
         * Ersetzt einen Eintrag durch die bearbeitete Zuordnung.
         *
         * @param {number} songbookIndex Index des Eintrags.
         * @param {import('../../Types/LiturgyEditorTypes').EditableSongbook} songbook Neue Zuordnung.
         * @returns {void}
         */
        updateSongbook(songbookIndex, songbook) {
            this.mySongbooks.splice(songbookIndex, 1, songbook)
            this.$emit('update:modelValue', [...this.mySongbooks])
        },
        confirmEdit() {
            this.editing = -1
            this.$emit('update:modelValue', [...this.mySongbooks])
        },
        /**
         * Löscht einen Eintrag aus der Liste.
         *
         * @param {number} songbookIndex Index des Eintrags.
         * @returns {void}
         */
        deleteEntry(songbookIndex) {
            this.mySongbooks.splice(songbookIndex, 1)
            this.$emit('update:modelValue', [...this.mySongbooks])
        },
        addEntry() {
            this.mySongbooks.push({
                code: '',
                description: '',
                id: null,
                image: null,
                isbn: null,
                name: '',
                pivot: {
                    reference: '',
                    song_id: null,
                    songbook_id: null,
                    color: '',
                },
            })
            this.editing = this.mySongbooks.length - 1
            this.$emit('update:modelValue', [...this.mySongbooks])
        },
        /**
         * Erstellt aus der Zuordnung ein separates Lied.
         *
         * @param {import('../../Types/LiturgyEditorTypes').EditableSongbook} songbook Zuordnung.
         * @returns {void}
         */
        splitOffEntry(songbook) {
            if (!confirm('Willst du wirklich ein separates Lied aus diesem Eintrag erstellen?'))
                return
            this.$inertia.post(
                route('song.songbook.split', {
                    song: songbook.pivot.song_id,
                    reference: songbook.pivot.songbook_id,
                }),
                {},
                { preserveState: false },
            )
        },
    },
}
</script>

<style scoped>
div.color {
    margin-top: 0.5em;
    height: 10px;
    width: 10px;
    border: solid 1px lightgray;
    background-color: transparent;
    border-radius: 0;
}
</style>
