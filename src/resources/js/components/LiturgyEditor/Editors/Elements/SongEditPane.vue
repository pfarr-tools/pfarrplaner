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
    <div class="song-edit-pane">
        <TabHeaders>
            <TabHeader
                id="home"
                :active-tab="activeTab"
                title="Allgemeines"
                :switch-handler="true"
                @tab="activeTab = $event"
            />
            <TabHeader
                id="text"
                :active-tab="activeTab"
                title="Text"
                :switch-handler="true"
                @tab="activeTab = $event"
            />
            <TabHeader
                id="songbooks"
                :active-tab="activeTab"
                title="Liederbücher"
                :switch-handler="true"
                @tab="activeTab = $event"
            />
        </TabHeaders>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <FormInput
                    :model-value="mySong.song.title ?? null"
                    label="Titel des Lieds"
                    @update:model-value="mySong.song.title = $event"
                />
                <FormTextarea
                    v-model="mySong.song.copyrights"
                    label="Copyrights"
                />
            </Tab>
            <Tab
                id="text"
                :active-tab="activeTab"
            >
                <FormTextarea
                    v-model="mySong.song.refrain"
                    label="Kehrvers"
                    placeholder="Leer lassen, wenn es keinen Kehrvers gibt"
                />
                <div class="row">
                    <div class="col-1 form-group">
                        <label>Strophe</label>
                    </div>
                    <div class="col-10 form-group">
                        <label>Text der Strophe</label>
                    </div>
                </div>
                <div
                    v-for="(verse, verseKey) in mySong.song.verses"
                    :key="verseKey"
                    class="mb-2"
                >
                    <div class="row">
                        <div class="col-1">
                            <FormInput
                                :id="`songPaneVerseNumber${verseKey}`"
                                v-model="verse.number"
                                label=""
                            />
                        </div>
                        <div class="col-10">
                            <FormTextarea
                                :id="`songPaneVerseText${verseKey}`"
                                v-model="verse.text"
                                label=""
                            />
                            <div class="form-check-inline">
                                <input
                                    v-model="verse.refrain_before"
                                    type="checkbox"
                                />
                                &nbsp;Kehrvers vor dieser Strophe
                            </div>
                            <div class="form-check-inline">
                                <input
                                    v-model="verse.refrain_after"
                                    type="checkbox"
                                />
                                &nbsp;Kehrvers nach dieser Strophe
                            </div>
                        </div>
                        <div
                            class="col-1 text-end"
                            style="margin-top: 2em"
                        >
                            <button
                                class="btn btn-sm btn-danger"
                                @click.prevent="deleteVerse(Number(verseKey))"
                            >
                                <span class="mdi mdi-delete" />
                            </button>
                        </div>
                    </div>
                </div>
                <hr />
                <div class="form-group">
                    <button
                        class="btn btn-sm btn-light"
                        @click.prevent="addVerse"
                    >
                        Strophe hinzufügen
                    </button>
                </div>
            </Tab>
            <Tab
                id="songbooks"
                :active-tab="activeTab"
            >
                <SongbookList v-model="mySong.song.songbooks" />
            </Tab>
        </Tabs>
    </div>
</template>

<script>
import SongbookList from './SongbookList.vue'
import TabHeaders from '../../../Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../Ui/tabs/tabHeader.vue'
import Tabs from '../../../Ui/tabs/tabs.vue'
import Tab from '../../../Ui/tabs/tab.vue'
import FormInput from '../../../Ui/forms/FormInput.vue'
import FormTextarea from '../../../Ui/forms/FormTextarea.vue'

/**
 * Lied mit den im Editor bearbeiteten Feldern.
 *
 * @typedef {import('../../Types/LiturgyEditorTypes').Song & {
 *   songbooks: import('../../Types/LiturgyEditorTypes').EditableSongbook[]
 * }} EditableSong
 */

/**
 * Datenstruktur des Lied-Editors.
 *
 * @typedef {{ song: EditableSong }} SongEditData
 */

export default {
    name: 'SongEditPane',
    components: { FormTextarea, FormInput, Tab, Tabs, TabHeader, TabHeaders, SongbookList },
    props: {
        song: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        /** @type {SongEditData} */
        const song = /** @type {SongEditData} */ (/** @type {unknown} */ (this.song))
        return {
            activeTab: 'home',
            mySong: {
                ...song,
                song: {
                    ...song.song,
                    verses: (song.song.verses ?? []).map((verse) => ({ ...verse })),
                },
            },
        }
    },
    methods: {
        addVerse() {
            this.mySong.song.verses.push({
                id: -1,
                number: this.mySong.song.verses.length + 1,
                text: '',
                refrain_before: false,
                refrain_after: false,
            })
        },
        /**
         * Löscht die Strophe am angegebenen Index.
         *
         * @param {number} verseIndex Index der zu löschenden Strophe.
         * @returns {void}
         */
        deleteVerse(verseIndex) {
            this.mySong.song.verses.splice(verseIndex, 1)
        },
    },
}
</script>

<style scoped></style>
