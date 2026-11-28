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
        <template v-slot:navbar-left>
            <SaveButton @click="saveSong" />
        </template>
        <template v-slot:tab-headers>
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
                    label="Titel des Lieds"
                    v-model="mySong.title"
                />
                <FormTextarea
                    label="Copyrights"
                    v-model="mySong.copyrights"
                />
            </Tab>
            <Tab
                id="text"
                :active-tab="activeTab"
            >
                <FormTextarea
                    label="Kehrvers"
                    v-model="mySong.refrain"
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
                                label=""
                                v-model="verse.number"
                            />
                        </div>
                        <div class="col-10">
                            <FormTextarea
                                :id="`verseText${verseIndex}`"
                                label=""
                                v-model="verse.text"
                            />
                            <div class="form-check-inline">
                                <input
                                    type="checkbox"
                                    v-model="verse.refrain_before"
                                />
                                &nbsp; Kehrvers vor dieser Strophe
                            </div>
                            <div class="form-check-inline">
                                <input
                                    type="checkbox"
                                    v-model="verse.refrain_after"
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
                                <span class="mdi mdi-delete"></span>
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
                    label="Alternative EG-Nummer"
                    v-model="mySong.alt_eg"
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
    props: ['song'],
    data() {
        return {
            mySong: __.cloneDeep(this.song),
            activeTab: 'home',
        }
    },
    watch: {
        song: {
            deep: true,
            handler(song) {
                this.mySong = __.cloneDeep(song)
            },
        },
    },
    methods: {
        saveSong() {
            if (this.mySong.id) {
                this.$inertia.patch(route('admin.song.update', this.mySong.id), this.mySong)
            } else {
                this.$inertia.post(route('admin.songs.store'), this.mySong)
            }
        },
        addVerse() {
            this.mySong.verses.push({
                id: -1,
                number: this.mySong.verses.length + 1,
                text: '',
                refrain_before: false,
                refrain_after: false,
            })
        },
        /**
         * Entfernt die Strophe am angegebenen Index.
         *
         * @param {number | string} verseIndex Index der zu entfernenden Strophe.
         * @returns {void}
         */
        deleteVerse(verseIndex) {
            this.mySong.verses.splice(Number(verseIndex), 1)
        },
    },
}
</script>

<style scoped></style>
