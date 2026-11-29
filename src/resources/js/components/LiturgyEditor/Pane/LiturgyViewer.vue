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
    <div class="liturgy-tree pb-4">
        <div class="row py-2 border-bottom mb-2">
            <div class="col-md-6" />
            <div class="col-md-6 text-end" />
        </div>
        <div
            v-for="(block, blockIndex) in blocks"
            :key="block.id"
            class="liturgy-block"
        >
            <div
                :ref="'block' + blockIndex"
                :key="'block' + blockIndex"
                class="row"
            >
                <div class="col-11 liturgy-block-title">
                    <span
                        class="mdi mdi-drag-horizontal handle me-1"
                        title="Klicken und ziehen, um die Position im Ablauf zu verändern"
                    />
                    <span
                        class="mdi mdi-chevron-right-circle"
                        style="display: none"
                    />
                    {{ block.title }}
                </div>
                <div
                    v-if="editable"
                    class="col-1 text-end"
                />
            </div>
            <div
                v-for="(item, itemIndex) in block.items"
                :key="item.id"
                class="liturgy-item"
                :data-block-index="blockIndex"
                :data-item-index="itemIndex"
            >
                <div
                    :ref="'block' + blockIndex + '_item' + itemIndex"
                    class="row item"
                    title="Klicken, um zu bearbeiten."
                >
                    <div class="col-sm-3 item-title">
                        <span
                            class="fa data-type-icon handle me-1"
                            :class="icons[item.data_type]"
                            title="Klicken und ziehen, um die Position im Ablauf zu verändern"
                        />
                        <span
                            class="mdi mdi-chevron-right-circle"
                            style="display: none"
                        />
                        {{ item.title }}
                    </div>
                    <div
                        v-if="item.data_type == 'sermon'"
                        class="col-sm-4"
                    >
                        <div v-if="myService.sermon === null">
                            <i>Für diesen Gottesdienst ist noch keine Predigt angelegt.</i>
                        </div>
                        <div v-else>
                            {{ myService.sermon.title
                            }}<span v-if="myService.sermon.subtitle"
                                >: {{ myService.sermon.subtitle }}</span
                            >
                            <div
                                v-if="myService.sermon.reference"
                                class="text-sm text-muted"
                            >
                                {{ myService.sermon.reference }}
                            </div>
                        </div>
                    </div>
                    <div
                        v-else
                        class="col-sm-4"
                    >
                        {{ itemDescription(item) }}
                        <span
                            v-if="item.data.needs_replacement"
                            class="badge"
                            :class="dataReplacerClass(item)"
                        >
                            <span
                                class="mdi mdi-account"
                                :title="dataReplacerTitle(item)"
                            />
                        </span>
                        <span
                            v-if="
                                item.data_type == 'song' &&
                                item.data.song &&
                                item.data.song.notation
                            "
                            class="mdi mdi-music text-success"
                            title="Zu diesem Lied sind Noten vorhanden."
                        />
                    </div>
                    <div class="col-sm-2 responsible-list">
                        <div v-if="item.data.responsible.length > 0">
                            <span
                                v-for="record in item.data.responsible"
                                :key="String(record)"
                                class="badge bg-light"
                            >
                                <RichText :html="displayResponsible(record)" />
                            </span>
                        </div>
                    </div>
                    <div class="col-sm-2">
                        <div class="row">
                            <ItemStartingTime
                                class="col-6"
                                :item="item"
                                :service="service"
                            />
                            <ItemTextStats
                                class="col-6"
                                :item="item"
                                :service="service"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div
            v-if="blocks.length > 0"
            class="row"
        >
            <div class="col-sm-7" />
            <div
                class="col-sm-2"
                style="border-top: solid 1px lightgray"
            >
                <small>Berechnetes Ende:</small>
            </div>
            <div class="col-sm-2">
                <div class="row">
                    <ItemStartingTime
                        class="col-6"
                        style="border-top: solid 1px lightgray"
                        :item="{ id: -1 }"
                        :service="service"
                    />
                    <ItemStartingTime
                        class="col-6"
                        style="border-top: solid 1px lightgray"
                        :item="{ id: -1 }"
                        :service="service"
                        start="00:00"
                    />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import ItemTextStats from '../Elements/ItemTextStats.vue'
import ItemStartingTime from '../Elements/ItemStartingTime.vue'
const axios = window.axios
import { typedApi } from '../Types/ApiClient.js'
import RichText from '@/components/Ui/elements/RichText.vue'

export default {
    name: 'LiturgyViewer',
    components: {
        ItemStartingTime,
        ItemTextStats,
        RichText,
    },
    provide() {
        const lists = {}

        Object.defineProperty(lists, 'songs', {
            enumerable: true,

            /** Stellt die Liedliste für untergeordnete Komponenten bereit. */
            get: () => this.songList,
        })
        Object.defineProperty(lists, 'texts', {
            enumerable: true,

            /** Stellt die Liste der liturgischen Texte für untergeordnete Komponenten bereit. */
            get: () => this.texts,
        })
        Object.defineProperty(lists, 'sermons', {
            enumerable: true,

            /** Stellt die Liste der Predigten für untergeordnete Komponenten bereit. */
            get: () => this.sermons,
        })
        Object.defineProperty(lists, 'ministries', {
            enumerable: true,

            /** Stellt die Liste der Dienste für untergeordnete Komponenten bereit. */
            get: () => this.ministries,
        })
        return {
            lists,
        }
    },
    props: {
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        sheets: {
            /** @type {import('vue').PropType<Record<string, import('../Types/LiturgyEditorTypes').LiturgySheet>>} */
            type: Object,
            /** Ohne übergebene Liedblätter bleibt die Sammlung leer. */
            default: () => ({}),
        },
        agendaMode: {
            type: Boolean,
            default: false,
        },
        autoFocusBlock: {
            type: String,
            default: null,
        },
        autoFocusItem: {
            type: String,
            default: null,
        },
        ministries: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Person[]>} */
            type: Array,
            /** Ohne übergebene Dienste bleibt die Liste leer. */
            default: () => [],
        },
        markers: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
    },
    emits: ['update-focus'],
    data() {
        const myService = this.service
        const myBlocks = /** @type {import('../Types/LiturgyEditorTypes').LiturgyBlock[]} */ ([
            ...(myService.liturgy_blocks || []),
        ])
        myBlocks.forEach(function (val, idx) {
            myBlocks[idx].data_type = 'block'
            myBlocks[idx].typeDescription = 'Abschnitt'
            myBlocks[idx].editing = false
            myBlocks[idx].items.forEach(function (val2, idx2) {
                myBlocks[idx].items[idx2].editing = false
                if (myBlocks[idx].items[idx2].data.responsible === undefined)
                    myBlocks[idx].items[idx2].data.responsible = []
            })
        })

        return {
            myService,
            apiToken: /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            ).currentUser.data.api_token,
            reloadingTree: false,
            treeState: Math.random().toString(36).substr(2, 9),
            icons: /** @type {Record<string, string>} */ ({
                freetext: 'mdi mdi-text',
                psalm: 'mdi mdi-hands-pray',
                reading: 'mdi mdi-book-open-variant',
                sermon: 'mdi mdi-microphone',
                song: 'mdi mdi-music',
            }),
            blocks: myBlocks,
            focusedBlock: /** @type {number | null} */ (null),
            focusedItem: /** @type {number | null} */ (null),
            editable: true,
            importFrom: /** @type {number | null} */ (null),
            modalOpen: false,
            sermons: /** @type {import('../Types/LiturgyEditorTypes').Sermon[]} */ ([]),
            songList: /** @type {import('../Types/LiturgyEditorTypes').SongReference[]} */ ([]),
            texts: /** @type {import('../Types/LiturgyEditorTypes').LiturgicalText[]} */ ([]),
            sources: /** @type {unknown[]} */ ([]),
            sourceSelectizeSettings: {
                placeholder: 'Bitte warten, Quellen werden geladen...',
                valueField: 'id',
                labelField: 'name',
                searchField: ['name'],
                optgroupField: 'group',
                optgroupLabelField: 'groupName',
                optgroupValueField: 'groupName',
                optgroups: [{ groupName: 'Vorlagen' }, { groupName: 'Gottesdienste' }],
            },
        }
    },
    /**
     * Load existing sources
     * @returns {Promise<void>}
     */
    async created() {
        typedApi(this.$api)()
            .get(
                route('api.liturgy.sources', {
                    serviceId: this.service.id,
                }),
            )
            .then((response) => {
                if (response.data) {
                    this.sources = response.data
                    this.sourceSelectizeSettings.placeholder = 'Ablaufelemente importieren...'
                    this.importFrom = -1
                }
            })

        axios
            .get(route('liturgy.sermons', [this.myService.slug]))
            .then((response) => (this.sermons = response.data))
        typedApi(this.$api)()
            .get(route('api.liturgy.text.list'))
            .then((response) => (this.texts = response.data))
        typedApi(this.$api)()
            .get(route('api.liturgy.song.select'))
            .then((response) => {
                this.songList = response.data
            })
    },
    /**
     * Fokussiert die per URL vorgegebenen Elemente nach dem Aufbau der Ansicht.
     *
     * @returns {void}
     */
    mounted() {
        if (this.autoFocusItem && this.autoFocusBlock) {
            const autoFocusBlock = parseInt(this.autoFocusBlock)
            const autoFocusItem = parseInt(this.autoFocusItem)
            let foundBlock = /** @type {number | false} */ (false)
            let foundItem = /** @type {number | false} */ (false)
            this.blocks.forEach((block, blockIndex) => {
                block.items.forEach((item, itemIndex) => {
                    if (block.id === autoFocusBlock && item.id === autoFocusItem) {
                        foundBlock = blockIndex
                        foundItem = itemIndex
                    }
                })
            })
            if (foundBlock !== false && foundItem !== false) this.focusItem(foundBlock, foundItem)
        } else if (this.autoFocusBlock) {
            const autoFocusBlock = parseInt(this.autoFocusBlock)
            let foundBlock = /** @type {number | false} */ (false)
            this.blocks.forEach((block, blockIndex) => {
                if (block.id === autoFocusBlock) foundBlock = blockIndex
            })
            if (foundBlock !== false) this.focusBlock(foundBlock)
        }
    },
    beforeUnmount() {
        // here we need to do some dirty checking and saving!
    },
    methods: {
        /**
         * Legt einen neuen Abschnitt an.
         *
         * @returns {void}
         */
        addBlock() {
            typedApi(this.$api)()
                .post(
                    route('api.liturgy.block.store', {
                        service: this.service.id,
                    }),
                    {
                        title: 'Abschnitt ' + (this.blocks.length + 1),
                    },
                )
                .then((response) => {
                    const block = response.data
                    if (block.items === undefined) block.items = []
                    block.data_type = 'block'
                    block.typeDescription = 'Abschnitt'
                    block.editing = false
                    const blockIndex = this.blocks.push(response.data)
                    this.focusBlock(blockIndex - 1)
                })
        },
        /**
         * Löscht einen Abschnitt.
         *
         * @param {number} index Index des Abschnitts.
         * @returns {void}
         */
        deleteBlock(index) {
            typedApi(this.$api)()
                .delete(
                    route('api.liturgy.block.destroy', {
                        block: this.blocks[index].id,
                    }),
                )
                .then((_response) => {
                    this.blocks.splice(index, 1)
                })
        },
        /**
         * Speichert die Sortierung der Abschnitte und Elemente.
         *
         * @returns {void}
         */
        saveState() {
            let i = 0
            this.blocks.forEach(function (block) {
                block.sortable = i++
                let j = 0
                block.items.forEach(function (item) {
                    item.sortable = j++
                })
            })

            typedApi(this.$api)()
                .post(route('api.liturgy.tree.save', { service: this.service.id }), {
                    blocks: this.blocks,
                })
                .then((response) => this.reloadTree(response.data))
        },
        /**
         * Fügt ein neues Element in einen Abschnitt ein.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @param {'Freetext' | 'Psalm' | 'Reading' | 'Sermon' | 'Song'} type Elementtyp.
         * @returns {void | boolean}
         */
        addItem(blockIndex, type) {
            if (!this.editable) return false
            let obj
            switch (type) {
                case 'Freetext':
                    obj = {
                        title: 'Freier Text',
                        data_type: 'freetext',
                        data: { description: '' },
                    }
                    break
                case 'Psalm':
                    obj = {
                        title: 'Psalmgebet',
                        data_type: 'psalm',
                    }
                    break
                case 'Reading':
                    obj = {
                        title: 'Schriftlesung',
                        data_type: 'reading',
                        data: { reference: '' },
                    }
                    break
                case 'Sermon':
                    obj = {
                        title: 'Predigt',
                        data_type: 'sermon',
                    }
                    break
                case 'Song':
                    obj = {
                        title: 'Lied',
                        data_type: 'song',
                    }
                    break
            }
            typedApi(this.$api)()
                .post(
                    route('api.liturgy.item.store', {
                        block: this.blocks[blockIndex].id,
                    }),
                    obj,
                )
                .then((response) => {
                    const item = response.data.item
                    if (item.data.length === 0) item.data = {}
                    if (item.data.responsible === undefined) item.data.responsible = []
                    const itemIndex = this.blocks[blockIndex].items.push(item)
                    this.focusItem(blockIndex, itemIndex - 1)
                })
            //var index = this.blocks[blockIndex].items.push(obj);
        },
        /**
         * Löscht ein Element aus einem Abschnitt.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @param {number} itemIndex Index des Elements.
         * @returns {void}
         */
        deleteItem(blockIndex, itemIndex) {
            typedApi(this.$api)()
                .delete(
                    route('api.liturgy.item.destroy', {
                        item: this.blocks[blockIndex].items[itemIndex].id,
                    }),
                )
                .then((_response) => {
                    this.blocks[blockIndex].items.splice(itemIndex, 1)
                })
        },
        /**
         * Fokussiert einen Abschnitt zur Bearbeitung.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @returns {void | boolean}
         */
        focusBlock(blockIndex) {
            if (!this.editable) return false
            if (this.focusedBlock === blockIndex) {
                this.blocks[blockIndex].editing = false
                this.focusOff()
            } else {
                this.focusOff()
                this.blocks[blockIndex].editing = true
                this.focusedBlock = blockIndex
                this.focusedItem = null
                this.updateFocus(this.blocks[blockIndex])
                this.scrollToRef('block' + blockIndex)
            }
        },
        /**
         * Fokussiert ein Element zur Bearbeitung.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @param {number} itemIndex Index des Elements.
         * @returns {void | boolean}
         */
        focusItem(blockIndex, itemIndex) {
            if (!this.editable) return false
            if (this.focusedBlock === blockIndex && this.focusedItem === itemIndex) {
                this.blocks[blockIndex].items[itemIndex].editing = false
                this.focusOff()
            } else {
                this.focusOff()
                this.blocks[blockIndex].items[itemIndex].editing = true
                this.focusedBlock = blockIndex
                this.focusedItem = itemIndex
                this.updateFocus(this.blocks[blockIndex].items[itemIndex])
            }
        },
        /**
         * Beendet die Bearbeitung.
         *
         * @returns {void}
         */
        focusOff() {
            this.focusedBlock = this.focusedItem = null
            this.updateFocus(null)
        },
        /**
         * Erzeugt die Kurzbeschreibung eines Ablaufelements.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} item Ablaufelement.
         * @returns {string} Kurzbeschreibung.
         */
        itemDescription(item) {
            switch (item.data_type) {
                case 'freetext': {
                    if (null === item.data.description) return ''
                    if (undefined === item.data.description) return ''
                    const s = item.data.description
                        .replaceAll('<p>', '')
                        .replaceAll('</p>', '\r\n')
                        .replaceAll('<br>', '\n')
                        .replaceAll('<br />', '\n')
                        .replaceAll('<br/>', '\n')
                    return s.length > 40 ? s.substr(0, 40) + '...' : s
                }
                case 'psalm': {
                    if (item.data.psalm === undefined) return ''
                    let title = item.data.psalm.title || ''
                    if (item.data.psalm.reference) {
                        title = item.data.psalm.reference + ' ' + title
                    }
                    if (item.data.psalm.songbook_abbreviation) {
                        title = item.data.psalm.songbook_abbreviation + ' ' + title
                    } else if (item.data.psalm.songbook) {
                        title = item.data.psalm.songbook + ' ' + title
                    }
                    return title
                }
                case 'sermon':
                    return ''
                case 'reading':
                    return item.data.reference || ''
                case 'song': {
                    if (item.data.song === undefined) return ''
                    if (item.data.song.song === undefined) return ''
                    let title = item.data.song.song.title || ''
                    if (item.data.song.altEG) {
                        title = '(EG ' + item.data.song.altEG + ') ' + title
                    }
                    if (item.data.song.reference) {
                        title = item.data.song.reference + ' ' + title
                    }
                    if (item.data.song.code) {
                        title = item.data.song.code + ' ' + title
                    } else if (item.data.song.songbook) {
                        title = item.data.song.songbook.name + ' ' + title
                    }
                    if (item.data.verses) {
                        title = title + ', ' + item.data.verses
                    }
                    return title
                }
            }
            return ''
        },
        /**
         * Gibt den Fokuswechsel an die Elternkomponente weiter.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem | import('../Types/LiturgyEditorTypes').LiturgyBlock | null} object Fokussiertes Objekt.
         * @returns {void}
         */
        updateFocus(object) {
            this.editable = object === null
            this.$emit('update-focus', this.focusedBlock, this.focusedItem, object)
        },
        /**
         * Übernimmt die vom Server zurückgegebenen Daten in die Ansicht.
         *
         * @param {{ service?: import('../Types/LiturgyEditorTypes').Service, tree?: import('../Types/LiturgyEditorTypes').LiturgyBlock[] } | null} data Antwort des Servers.
         * @returns {void}
         */
        reloadTree(data = null) {
            if (!data) return
            if (data.service) this.myService = data.service
            if (data.tree) {
                this.myService.liturgy_blocks = data.tree
                this.blocks = data.tree
            }

            for (const idx in this.blocks) {
                this.blocks[idx].data_type = 'block'
                this.blocks[idx].typeDescription = 'Abschnitt'
                this.blocks[idx].editing = false
                for (const idx2 in this.blocks[idx].items) {
                    this.blocks[idx].items[idx2].editing = false
                    if (this.blocks[idx].items[idx2].data.responsible === undefined)
                        this.blocks[idx].items[idx2].data.responsible = []
                }
            }

            this.reloadingTree = false
            this.treeState = Math.random().toString(36).substr(2, 9)
        },
        /**
         * Speichert den aktuellen Ablaufplan.
         *
         * @returns {void}
         */
        save() {
            this.reloadingTree = true
            typedApi(this.$api)()
                .post(
                    route('api.liturgy.tree.save', {
                        service: this.service.id,
                    }),
                    { blocks: this.blocks },
                )
                .then((response) => this.reloadTree(response.data))
        },
        /**
         * Erzeugt die Anzeige für eine verantwortliche Person oder Gruppe.
         *
         * @param {string | import('../Types/LiturgyEditorTypes').Person} record Verantwortlicher.
         * @returns {string} HTML für die Anzeige.
         */
        displayResponsible(record) {
            let title = ''
            if (typeof record !== 'string') return ''
            const tmp = record.split(':')
            if (tmp[0] === 'user') {
                this.myService.participants.forEach(function (person) {
                    if (String(person.id) === tmp[1])
                        title = '<span class="mdi mdi-account-check"></span> ' + person.name
                })
                return title
            } else if (tmp[0] === 'ministry') {
                const pageProps =
                    /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
                        /** @type {unknown} */ (this.$page.props)
                    )
                switch (tmp[1]) {
                    case 'pastors':
                        return (
                            '<span class="mdi mdi-account-multiple"></span> ' +
                            pageProps.labels.pastor
                        )
                    case 'organists':
                        return (
                            '<span class="mdi mdi-account-multiple"></span> ' +
                            pageProps.labels.organist
                        )
                    case 'sacristans':
                        return (
                            '<span class="mdi mdi-account-multiple"></span> ' +
                            pageProps.labels.sacristan
                        )
                }
                return '<span class="mdi mdi-account-multiple"></span> ' + tmp[1]
            } else {
                return '<span class="mdi mdi-account-question"></span> ' + tmp[1]
            }
        },
        /**
         * Importiert Elemente aus einem ausgewählten Gottesdienst.
         *
         * @returns {void}
         */
        importElements() {
            this.modalOpen = false
            if (this.importFrom === -1) return
            this.reloadingTree = true
            typedApi(this.$api)()
                .post(
                    route('api.liturgy.tree.import', {
                        service: this.service.id,
                        source: this.importFrom,
                    }),
                )
                .then((response) => {
                    this.reloadTree(response.data)
                })
        },
        /**
         * Erzeugt den Tooltip für einen Platzhalter-Ersetzer.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} item Ablaufelement.
         * @returns {string} Tooltip-Text.
         */
        dataReplacerTitle(item) {
            if (!item.data.needs_replacement) return ''
            let t = 'Dieses Element wird mit Hilfe von persönlichen Daten '
            let error = ''
            let replacerObject =
                /** @type {import('../Types/LiturgyEditorTypes').RiteEvent | null} */ (null)
            const serviceByType =
                /** @type {Record<string, import('../Types/LiturgyEditorTypes').RiteEvent[]>} */ (
                    /** @type {unknown} */ (this.service)
                )
            const relevantEvents = serviceByType[String(item.data.needs_replacement) + 's'] || []
            relevantEvents.forEach((obj) => {
                if (String(obj.id) === String(item.data.replacement)) replacerObject = obj
            })
            if (null === replacerObject) item.data.replacement = null
            switch (item.data.needs_replacement) {
                case 'funeral':
                    t += 'für eine Bestattung'
                    if (!item.data.replacement) {
                        error = 'Es ist noch keine Bestattung ausgewählt!'
                        if (this.myService.funerals.length === 0)
                            error += ' Dem Gottesdienst sind keine Bestattungen zugeordnet!'
                    } else {
                        t += ' (' + replacerObject?.buried_name + ')'
                    }
                    break
                case 'baptism':
                    t += 'für eine Taufe'
                    if (!item.data.replacement) {
                        3
                        error = 'Es ist noch keine Taufe ausgewählt!'
                        if (this.myService.baptisms.length === 0)
                            error += ' Dem Gottesdienst sind keine Taufen zugeordnet!'
                    } else {
                        t += ' (' + replacerObject?.candidate_name + ')'
                    }
                    break
                case 'wedding':
                    t += 'für eine Trauung'
                    if (!item.data.replacement) {
                        error = 'Es ist noch keine Trauung ausgewählt!'
                        if (this.myService.weddings.length === 0)
                            error += ' Dem Gottesdienst sind keine Trauungen zugeordnet!'
                    } else {
                        t +=
                            ' (' +
                            replacerObject?.spouse1_name +
                            ' / ' +
                            replacerObject?.spouse2_name +
                            ')'
                    }
                    break
            }
            t += ' angepasst.' + (error ? ' ' + error : '')
            return t
        },
        /**
         * Ermittelt die CSS-Klasse für den Platzhalter-Ersetzer.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} item Ablaufelement.
         * @returns {string} CSS-Klasse.
         */
        dataReplacerClass(item) {
            if (!item.data.needs_replacement) return ''
            if (!item.data.replacement) return 'badge-danger'
            return 'badge-success'
        },
        /**
         * Scrollt zu einem Referenz-element in der Ansicht.
         *
         * @param {string} refId Name der Referenz.
         * @returns {void}
         */
        scrollToRef(refId) {
            this.$nextTick(function () {
                const ref = /** @type {{ $el?: HTMLElement } | undefined} */ (
                    /** @type {unknown} */ (this.$refs[refId])
                )
                const el = ref?.$el
                if (!el) return
                window.scrollTo(el.offsetLeft, el.offsetTop)
            })
        },
        /**
         * Verwirft die Bearbeitung eines Elements oder Abschnitts.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem | import('../Types/LiturgyEditorTypes').LiturgyBlock} item Element oder Abschnitt.
         * @param {number} blockIndex Index des Abschnitts.
         * @param {number | null} itemIndex Index des Elements, oder null für Abschnitte.
         * @returns {void}
         */
        cancelEditing(item, blockIndex, itemIndex = null) {
            if (null !== itemIndex) {
                const editedItem =
                    /** @type {import('../Types/LiturgyEditorTypes').LiturgyItem} */ (
                        /** @type {unknown} */ (item)
                    )
                if (editedItem.data.responsible === undefined) editedItem.data.responsible = []
                this.blocks[blockIndex].items[itemIndex] = editedItem
                this.blocks[blockIndex].items[itemIndex].editing = false
            } else {
                const editedBlock =
                    /** @type {import('../Types/LiturgyEditorTypes').LiturgyBlock} */ (
                        /** @type {unknown} */ (item)
                    )
                this.blocks[blockIndex] = editedBlock
                this.blocks[blockIndex].editing = false
            }
            this.treeState = Math.random().toString(36).substr(2, 9)
            this.$forceUpdate()
            this.focusOff()
        },
    },
}
</script>

<style scoped>
.tree-loader {
    margin-top: 0;
    font-size: 6em;
    padding-top: 25vh;
    text-align: center;
}

.liturgy-block {
    padding: 3px 5px;
    margin: 5px;
}

.liturgy-block.focused {
    box-shadow: 0 0 5px rgba(81, 203, 238, 1);
    border: 1px solid rgba(81, 203, 238, 1);
}

.liturgy-blocks-list .liturgy-block:first-child {
    border-top: 0;
}

.liturgy-items-list {
    min-height: 10px;
}

.liturgy-block-title {
    font-weight: bold;
    font-size: 1.4em;
    color: rgb(145, 45, 125);
}

.liturgy-item {
    border-top: dotted 1px gray;
    padding: 3px 0;
    margin: 3px 0px;
}

.liturgy-item.focused .item-title {
    padding-left: 13px;
    font-weight: bold;
}

.liturgy-item.focused .item-title span.fa,
.liturgy-block.focused .liturgy-block-title span.fa {
    display: inline !important;
}

.liturgy-item.focused {
    box-shadow: 0 0 5px rgba(81, 203, 238, 1);
    border: 1px solid rgba(81, 203, 238, 1);
}

.liturgy-items-list .liturgy-item:first-child {
    border-top: 0;
}

.responsible-list {
    color: gray;
}

.source-select {
    text-align: left;
}

.ghost-item {
}

.item .handle {
    color: gray;
}

.data-type-icon {
    color: gray;
}

.row.item:hover {
    background-color: rgb(248, 249, 250);
}
</style>
