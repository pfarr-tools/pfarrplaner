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
    <div class="liturgy-item-song-editor">
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    id="liturgySongEditorTitle"
                    :model-value="editedElement.title ?? null"
                    label="Titel im Ablaufplan"
                    @update:model-value="editedElement.title = $event"
                />
                <div v-if="!injectedLists.songs || !injectedLists.songs.length">
                    <span class="mdi mdi-spin mdi-loading" /> Bitte warten, Liederliste wird
                    geladen...
                </div>
                <div v-else>
                    <FormSelectize
                        :key="songListState"
                        v-model="selectedSong"
                        label="Lied"
                        :options="injectedLists.songs"
                        @input="selectSong"
                    />
                    <div class="form-group">
                        <label for="songVersesInput">Zu singende Strophen</label>
                        <input
                            id="songVersesInput"
                            class="form-control"
                            :value="editedElement.data.verses"
                            placeholder="Gültiges Format z.B. 1-2+4; leer lassen = alle Strophen"
                            aria-describedby="songVersesHelp"
                            @input="updateQuote($event)"
                        />
                        <small
                            id="songVersesHelp"
                            class="form-text text-muted"
                        >
                            Strophen: {{ getVersesToDisplay(editedElement.data.verses) }}
                        </small>
                    </div>
                    <div class="form-group">
                        <inertia-link
                            class="btn btn-sm btn-light"
                            title="Neues Lied anlegen"
                            :href="route('admin.songs.create')"
                        >
                            Neues Lied
                        </inertia-link>
                        <inertia-link
                            v-if="
                                undefined != editedElement.data.song &&
                                undefined != editedElement.data.song.song &&
                                editedElement.data.song.song.id > 0
                            "
                            class="btn btn-sm btn-light"
                            title="Lied bearbeiten"
                            :href="route('admin.song.edit', [editedElement.data.song.song.id])"
                        >
                            Lied bearbeiten
                        </inertia-link>
                        <button
                            v-if="
                                undefined != editedElement.data.song &&
                                undefined != editedElement.data.song.song &&
                                editedElement.data.song.song.id != -1
                            "
                            class="btn btn-sm btn-light"
                            title="Lied im Noteneditor bearbeiten"
                            @click.prevent="editMusic"
                        >
                            <span class="mdi mdi-music" /> Lied im Noteneditor bearbeiten
                        </button>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <RichText
                    :key="editedElement.data.song.song?.id ?? -1"
                    :html="quote"
                    tag="div"
                    class="liturgical-text-quote"
                />
                <TextStats :text="quote" />
            </div>
        </div>
        <Modal
            v-if="modalOpen"
            :title="modalSong.song?.id == -1 ? 'Neues Lied' : 'Lied bearbeiten'"
            close-button-label="Lied speichern"
            cancel-button-label="Abbrechen"
            max-width="800"
            @close="modalOpen = false"
            @cancel="modalOpen = false"
        >
            <SongEditPane :song="modalSong" />
        </Modal>
    </div>
</template>

<script>
import Modal from '../../Ui/modals/Modal.vue'
import TextStats from '../Elements/TextStats.vue'
import RichText from '@/components/Ui/elements/RichText.vue'
import SongEditPane from './Elements/SongEditPane.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
const axios = window.axios
import { typedApi } from '../Types/ApiClient.js'

export default {
    name: 'SongEditor',
    components: {
        FormSelectize,
        FormInput,
        SongEditPane,
        TextStats,
        Modal,
        RichText,
    },
    inject: ['lists'],
    props: {
        element: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').SongItem>} */
            type: Object,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        agendaMode: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        const e = /** @type {import('../Types/LiturgyEditorTypes').SongItem} */ (
            /** @type {unknown} */ (this.element)
        )
        const ctx = /** @type {{ lists: import('../Types/LiturgyEditorTypes').InjectedLists }} */ (
            /** @type {unknown} */ (this)
        )

        const emptySong = /** @type {import('../Types/LiturgyEditorTypes').SongReference} */ (
            /** @type {unknown} */ ({
                id: -1,
                title: '',
                verses: [
                    { id: -1, number: '1', text: '', refrain_before: false, refrain_after: false },
                ],
                refrain: '',
                copyrights: '',
                songbook: '',
                songbook_abbreviation: '',
                reference: '',
            })
        )

        const responsible = e.data.responsible || []
        if (e.data['length'] === 0)
            e.data = { song: emptySong, verses: '', responsible: responsible }
        if (e.data === undefined || e.data === null)
            e.data = { song: emptySong, verses: '', responsible: responsible }
        if (typeof e.data !== 'object')
            e.data = { song: emptySong, verses: '', responsible: responsible }
        if (e.data.song === undefined || e.data.song === null) e.data.song = emptySong
        if (e.data.song.song === undefined || e.data.song.song === null)
            e.data.song.song = { verses: [], id: -1 }
        if (e.data.song.song.verses === undefined || e.data.song.song.verses === null)
            e.data.song.song.verses = []
        if (e.data.song.song.id === undefined || e.data.song.song.id === null)
            e.data.song.song.id = -1

        if (e.data.verses === undefined || e.data.verses === null) e.data.verses = ''

        return {
            apiToken: /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            ).currentUser.data.api_token,
            editedElement: e,
            emptySong: emptySong,
            songs: ctx.lists.songs,
            songList: /** @type {import('../Types/LiturgyEditorTypes').SongReference[]} */ ([]),
            songListState: 0,
            songbook: String(e.data.song.songbook) + '||' + e.data.song.songbook_abbreviation,
            songbooks: /** @type {string[] | null} */ (null),
            songIsDirty: false,
            selectedSong: /** @type {number | string | null} */ (e.data.song.id),
            component: this,
            modalSong: /** @type {import('../Types/LiturgyEditorTypes').SongReference} */ ({
                id: -1,
                song: { id: -1, verses: [] },
            }),
            modalOpen: false,
            quote: '',
        }
    },
    computed: {
        /**
         * Gibt die vom übergeordneten Editor bereitgestellten Auswahllisten zurück.
         *
         * @returns {import('../Types/LiturgyEditorTypes').InjectedLists} Die Auswahllisten.
         */
        injectedLists() {
            const ctx =
                /** @type {{ lists: import('../Types/LiturgyEditorTypes').InjectedLists }} */ (
                    /** @type {unknown} */ (this)
                )
            return ctx.lists
        },
    },
    watch: {
        'editedElement.data.verses': {
            handler: function (_newVal) {
                this.quote = this.quotableText()
            },
        },
        'editedElement.data.song': {
            handler: function (_oldVal, _newVal) {
                this.songIsDirty = true
                this.quote = this.quotableText()
            },
            deep: true,
        },
        songbook: {
            handler: function (newVal, _oldVal) {
                const tmp = newVal.split('||')
                this.editedElement.data.song.songbook = tmp[0]
                this.editedElement.data.song.songbook_abbreviation = tmp[1]
            },
        },
        'injectedLists.songs': {
            handler: function (_newVal, _oldVal) {
                this.selectSong(this.editedElement.data.song.id)
                this.songListState++
            },
        },
    },
    /**
     * Lädt die verfügbaren Gesangbücher.
     *
     * @returns {Promise<void>}
     */
    async created() {
        const response = await axios.get(route('liturgy.song.songbooks'))
        /** @type {Record<string, { title: string, abbreviation: string }>} */
        const songbooks = response.data
        if (songbooks) {
            /** @type {string[]} */
            const mySongbooks = []
            Object.values(songbooks).forEach((book) => {
                mySongbooks.push(book.title + '||' + book.abbreviation)
            })
            this.songbooks = mySongbooks
        }
    },
    mounted() {
        this.quote = this.quotableText()
        this.selectSong(this.editedElement.data.song.id)
    },
    methods: {
        /**
         * Select a song reference or clear the song assignment.
         *
         * @param {number|null|string} e Song reference ID or an empty value.
         * @returns {void}
         */
        selectSong(e) {
            if (e === null || e === undefined || e === '') {
                this.selectedSong = null
                this.editedElement.data.song = {
                    ...this.emptySong,
                    song: { id: -1, verses: [] },
                }
                this.quote = this.quotableText()
                this.$forceUpdate()
                return
            }
            const songId = Number(e)
            if (songId < 0) return
            if (this.songList[songId] === undefined || this.songList[songId] === null) {
                typedApi(this.$api)()
                    .get(
                        route('api.liturgy.song.single', {
                            songReferenceId: songId,
                        }),
                    )
                    .then((response) => {
                        this.songList[songId] =
                            /** @type {import('../Types/LiturgyEditorTypes').SongReference} */ (
                                response.data
                            )
                        this.editedElement.data.song = this.songList[songId]
                        this.quote = this.quotableText()
                        this.$forceUpdate()
                    })
            } else {
                this.editedElement.data.song = this.songList[songId]
                this.quote = this.quotableText()
                this.$forceUpdate()
            }
        },
        /**
         * Öffnet den Noteneditor für das ausgewählte Lied.
         *
         * @returns {void}
         */
        editMusic() {
            window.open(route('liturgy.song.musiceditor', [this.editedElement.data.song.id]))
        },
        /**
         * Speichert die Änderungen am Ablaufelement.
         *
         * @returns {void}
         */
        save: function () {
            const data = {
                ...this.editedElement,
                data: {
                    responsible: this.editedElement.data.responsible,
                    song: this.editedElement.data.song,
                    verses: this.editedElement.data.verses,
                },
            }
            this.$inertia.patch(
                route('liturgy.item.update', {
                    service: this.service.id,
                    block: this.element.liturgy_block_id,
                    item: this.element.id,
                }),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (data)
                ),
                { preserveState: false },
            )
            this.quote = this.quotableText()
        },
        /**
         * Erzeugt die Anzeigebezeichnung einer Liedreferenz.
         *
         * @param {import('../Types/LiturgyEditorTypes').SongReference} song Die Liedreferenz.
         * @returns {string} Die Anzeigebezeichnung.
         */
        displayTitle(song) {
            if (!song || !song.song) return ''
            let title = song.song.title || ''
            if (song.reference) {
                title = song.reference + ' ' + title
            }
            if (song.code) {
                title = song.code + ' ' + title
            } else if (song.songbook) {
                title = song.songbook.name + ' ' + title
            }
            return title
        },
        /**
         * Ermittelt die Nummern der anzuzeigenden Strophen.
         *
         * @param {string | null | undefined} range Strophenauswahl.
         * @returns {string[]} Nummern der anzuzeigenden Strophen.
         */
        getVersesToDisplay(range) {
            /** @type {string[]} */
            const verses = []
            if (null === range || undefined === range) return []
            if (!this.editedElement.data.song || !this.editedElement.data.song.song) return []
            if (range === '') {
                this.editedElement.data.song.song.verses.forEach(function (verse) {
                    verses.push(String(verse.number))
                })
                return verses
            }
            range.split('+').forEach(function (subRange) {
                if (subRange.indexOf('-') >= 0) {
                    const tmp = subRange.split('-')
                    const first = tmp[0] ?? ''
                    const last = tmp[1] ?? ''
                    if (first !== '' && last !== '') {
                        if (!Number.isNaN(Number(first)) && !Number.isNaN(Number(last))) {
                            for (let i = parseInt(first); i <= parseInt(last); i++) {
                                verses.push(i.toString())
                            }
                        }
                    } else if (first !== '') {
                        verses.push(first)
                    }
                } else {
                    if (subRange !== '') verses.push(subRange)
                }
            })
            return verses
        },
        /**
         * Erzeugt den zitierfähigen Text des ausgewählten Liedes.
         *
         * @returns {string} Der formatierte Text.
         */
        quotableText() {
            const e = this.editedElement
            const song = e.data.song.song
            if (!song) return ''

            let text = ''
            const title = this.displayTitle(e.data.song)
            if (title.trim().length > 0) {
                text = '<b>' + title + '</b>\n\n'
            }

            this.getVersesToDisplay(e.data.verses).forEach(function (verseNumber) {
                song.verses.forEach(function (verse) {
                    if (String(verse.number) === verseNumber) {
                        if (verse.refrain_before) {
                            text = text + '<p>' + song.refrain + '</p>'
                        }
                        text =
                            text +
                            '<p>' +
                            (String(verse.number) !== '' ? verse.number + '. ' : '') +
                            verse.text +
                            '</p>'
                        if (verse.refrain_after) {
                            text = text + '<p>' + song.refrain + '</p>'
                        }
                    }
                })
            })

            return text
        },
        /**
         * Formatiert die Bezeichnung eines Gesangbuchs.
         *
         * @param {string} songbook Gesangbuch in der Form „Titel||Abkürzung“.
         * @returns {string} Anzeigebezeichnung des Gesangbuchs.
         */
        songbookTitle(songbook) {
            const tmp = songbook.split('||')
            return tmp[0] + ' (' + tmp[1] + ')'
        },
        /**
         * Übernimmt die geänderte Strophenauswahl.
         *
         * @param {Event} event Eingabeereignis des Textfelds.
         * @returns {void}
         */
        updateQuote(event) {
            const target = /** @type {HTMLInputElement | null} */ (event.target)
            this.editedElement.data.verses = target?.value || ''
            this.quote = this.quotableText()
        },
    },
}
</script>

<style scoped>
.liturgy-item-song-editor {
    padding: 5px;
}

.liturgical-text-quote {
    padding: 20px;
    border-left: solid 3px lightgray;
    margin: 10px;
}
</style>
