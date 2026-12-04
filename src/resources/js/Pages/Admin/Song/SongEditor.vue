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
    <admin-layout title="Lied bearbeiten">
        <template #navbar-left>
            <SaveButton @click="saveSong" />
        </template>
        <template #tab-headers>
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
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <FormInput
                    v-model="mySong.title"
                    label="Titel des Lieds"
                />
                <FormTextarea
                    v-model="mySong.copyrights"
                    label="Copyrights"
                />
            </Tab>
            <Tab
                id="text"
                :active-tab="activeTab"
            >
                <FormTextarea
                    v-model="mySong.refrain"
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
                    v-for="(verse, verseIndex) in mySong.verses"
                    :key="verse.id || `verse-${verseIndex}`"
                >
                    <div class="row">
                        <div class="col-1">
                            <FormInput
                                :id="`verseNumber${verseIndex}`"
                                v-model="verse.number"
                                label=""
                            />
                        </div>
                        <div class="col-10">
                            <FormTextarea
                                :id="`verseText${verseIndex}`"
                                v-model="verse.text"
                                label=""
                            />
                            <div class="form-check-inline">
                                <input
                                    v-model="verse.refrain_before"
                                    type="checkbox"
                                />
                                &nbsp; Kehrvers vor dieser Strophe
                            </div>
                            <div class="form-check-inline">
                                <input
                                    v-model="verse.refrain_after"
                                    type="checkbox"
                                />
                                &nbsp; Kehrvers nach dieser Strophe
                            </div>
                        </div>
                        <div
                            class="col-1 text-end"
                            style="margin-top: 2em"
                        >
                            <button
                                class="btn btn-sm btn-danger"
                                @click.prevent="deleteVerse(verseIndex)"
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
                <SongbookList
                    v-model="mySong.songbooks"
                    :allow-split="true"
                />
                <hr class="mt-3" />
                <FormInput
                    v-model="mySong.alt_eg"
                    label="Alternative EG-Nummer"
                />
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import SongbookList from '../../../components/LiturgyEditor/Editors/Elements/SongbookList.vue'
import __ from 'lodash'

/**
 * Bearbeitbare Strophe eines Lieds.
 *
 * @typedef {{
 *   id: string | number,
 *   number: string | number,
 *   text: string,
 *   refrain_before: boolean,
 *   refrain_after: boolean,
 *   [key: string]: unknown
 * }} EditableVerse
 */

/**
 * Lied mit den Feldern, die der Editor bearbeitet.
 *
 * @typedef {{
 *   id?: string | number,
 *   title: string,
 *   copyrights: string,
 *   refrain: string,
 *   verses: EditableVerse[],
 *   songbooks: import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').EditableSongbook[],
 *   alt_eg: string,
 *   [key: string]: unknown
 * }} EditableSong
 */

/**
 * Normalisiert eine Strophe aus den Inertia-Props in ein bearbeitbares Objekt.
 *
 * @param {unknown} verse Rohwert einer Strophe.
 * @returns {EditableVerse} Strophe mit geklärten Feldtypen.
 */
function normalizeVerse(verse) {
    const source =
        verse && typeof verse === 'object' && !Array.isArray(verse)
            ? /** @type {Record<string, unknown>} */ (verse)
            : {}
    const id = source['id']
    const number = source['number']
    const text = source['text']
    return {
        ...source,
        id: typeof id === 'string' || typeof id === 'number' ? id : -1,
        number: typeof number === 'string' || typeof number === 'number' ? number : '',
        text: typeof text === 'string' ? text : '',
        refrain_before: Boolean(source['refrain_before']),
        refrain_after: Boolean(source['refrain_after']),
    }
}

/**
 * Normalisiert die Lieddaten aus den Inertia-Props in ein bearbeitbares Objekt.
 *
 * @param {unknown} song Rohwert des Lieds.
 * @returns {EditableSong} Lied mit geklärten Feldtypen.
 */
function normalizeSong(song) {
    const source =
        song && typeof song === 'object' && !Array.isArray(song)
            ? /** @type {Record<string, unknown>} */ (song)
            : {}
    const title = source['title']
    const copyrights = source['copyrights']
    const refrain = source['refrain']
    const altEg = source['alt_eg']
    const songbooks = source['songbooks']
    return {
        ...source,
        title: typeof title === 'string' ? title : '',
        copyrights: typeof copyrights === 'string' ? copyrights : '',
        refrain: typeof refrain === 'string' ? refrain : '',
        verses: Array.isArray(source['verses']) ? source['verses'].map(normalizeVerse) : [],
        songbooks: Array.isArray(songbooks)
            ? /** @type {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').EditableSongbook[]} */ (
                  /** @type {unknown} */ (songbooks)
              )
            : [],
        alt_eg: typeof altEg === 'string' ? altEg : '',
    }
}

export default {
    name: 'SongEditor',
    components: {
        SongbookList,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
        FormTextarea,
        FormInput,
        SaveButton,
    },
    props: {
        song: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            mySong: /** @type {EditableSong} */ (__.cloneDeep(normalizeSong(this.song))),
            activeTab: 'home',
        }
    },
    watch: {
        song: {
            deep: true,
            handler(song) {
                this.mySong = /** @type {EditableSong} */ (__.cloneDeep(normalizeSong(song)))
            },
        },
    },
    methods: {
        saveSong() {
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (this.mySong)
            )
            if (this.mySong.id) {
                this.$inertia.patch(
                    route(
                        'admin.song.update',
                        /** @type {Record<string, unknown>} */ (
                            /** @type {unknown} */ (String(this.mySong.id))
                        ),
                    ),
                    payload,
                )
            } else {
                this.$inertia.post(route('admin.songs.store'), payload)
            }
        },
        /**
         * Fügt eine neue, leere Strophe am Ende des Lieds hinzu.
         *
         * @returns {void}
         */
        addVerse() {
            const verse = /** @type {EditableVerse} */ ({
                id: -1,
                number: this.mySong.verses.length + 1,
                text: '',
                refrain_before: false,
                refrain_after: false,
            })
            this.mySong.verses.push(verse)
        },
        /**
         * Entfernt die Strophe am angegebenen Index.
         *
         * @param {number | string} verseIndex Index der zu entfernenden Strophe.
         * @returns {void}
         */
        deleteVerse(verseIndex) {
            this.mySong['verses'].splice(Number(verseIndex), 1)
        },
    },
}
</script>

<style scoped></style>
