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
        <div
            v-if="reloadingTree"
            class="tree-loader"
        >
            <span class="mdi mdi-spin mdi-loading" />
        </div>
        <div
            v-else
            class="liturgy-tree__surface"
        >
            <div
                v-if="editable && !blocks.length"
                class="liturgy-tree__empty"
            >
                <div class="liturgy-tree__empty-copy">Noch keine Abschnitte vorhanden.</div>
                <button
                    class="btn btn-primary"
                    @click.prevent.stop="addBlock()"
                >
                    <span class="mdi mdi-format-section me-1" />
                    Abschnitt einfügen
                </button>
            </div>
            <draggable
                :key="treeState + blocks.length"
                :list="blocks"
                item-key="id"
                group="blocks"
                :class="{ ghostClass: 'ghost-block' }"
                class="liturgy-blocks-list"
                :disabled="!editable"
                handle=".handle"
                @start="focusOff"
                @end="saveState"
            >
                <template #item="{ element: block, index: blockIndex }">
                    <div class="liturgy-block-shell">
                        <div
                            v-if="editable"
                            class="insert-zone insert-zone--section"
                        >
                            <div class="insert-zone__line" />
                            <button
                                class="btn btn-sm btn-outline-secondary insert-zone__section-button"
                                @click.prevent.stop="addBlock(blockIndex)"
                            >
                                <span class="mdi mdi-format-section me-md-1" />
                                <span class="d-none d-md-inline">Abschnitt hier einfügen</span>
                            </button>
                        </div>
                        <div
                            class="liturgy-block"
                            :class="{ focused: focusedBlock == blockIndex && focusedItem == null }"
                            @click="focusBlock(blockIndex)"
                        >
                            <div
                                :ref="'block' + blockIndex"
                                :key="'block' + blockIndex"
                                class="row align-items-center pe-2"
                            >
                                <div class="col-10 liturgy-block-title">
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
                                    class="col-2 text-end pe-2"
                                >
                                    <button
                                        class="btn btn-sm btn-danger liturgy-block__delete-button me-2"
                                        title="Abschnitt löschen"
                                        @click.stop="deleteBlock(blockIndex)"
                                    >
                                        <span class="mdi mdi-delete" />
                                    </button>
                                </div>
                            </div>
                            <DetailsPane
                                v-if="block.editing == true"
                                :service="service"
                                :element="block"
                                :agenda-mode="agendaMode"
                                :markers="markers"
                                @unfocus="cancelEditing($event, blockIndex)"
                            />
                            <div
                                v-if="editable"
                                class="insert-zone insert-zone--block"
                            >
                                <div class="insert-zone__line" />
                                <LiturgyInsertMenu
                                    label="Am Anfang einfügen"
                                    @insert="addItem(blockIndex, $event, 0)"
                                />
                            </div>

                            <draggable
                                :list="block.items"
                                item-key="id"
                                group="items"
                                class="liturgy-items-list"
                                handle=".handle"
                                :class="{ ghostClass: 'ghost-item' }"
                                :disabled="!editable"
                                @start="focusOff"
                                @end="saveState"
                            >
                                <template #item="{ element: item, index: itemIndex }">
                                    <div class="liturgy-item-shell">
                                        <div
                                            class="liturgy-item"
                                            :class="{
                                                focused:
                                                    focusedBlock == blockIndex &&
                                                    focusedItem == itemIndex,
                                            }"
                                            :data-block-index="blockIndex"
                                            :data-item-index="itemIndex"
                                            @click.stop="focusItem(blockIndex, itemIndex)"
                                        >
                                            <div
                                                :ref="'block' + blockIndex + '_item' + itemIndex"
                                                class="row item align-items-start"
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
                                                        <i
                                                            >Für diesen Gottesdienst ist noch keine
                                                            Predigt angelegt.</i
                                                        >
                                                    </div>
                                                    <div v-else>
                                                        <inertia-link
                                                            :href="
                                                                route('sermon.editor', {
                                                                    sermon: myService.sermon.id,
                                                                })
                                                            "
                                                            title="Hier klicken, um die Predigt zu bearbeiten"
                                                            @click.stop=""
                                                        >
                                                            {{ myService.sermon.title
                                                            }}<span v-if="myService.sermon.subtitle"
                                                                >:
                                                                {{
                                                                    myService.sermon.subtitle
                                                                }}</span
                                                            >
                                                        </inertia-link>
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
                                                            :key="record"
                                                            class="badge bg-light me-1"
                                                        >
                                                            <RichText
                                                                :html="displayResponsible(record)"
                                                            />
                                                        </span>
                                                    </div>
                                                    <div v-else>
                                                        <div v-if="editable">
                                                            <span
                                                                class="mdi mdi-account-multiple"
                                                            />
                                                            Hier klicken, um Verantwortliche
                                                            auszuwählen.
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-sm-2">
                                                    <div
                                                        v-if="!agendaMode"
                                                        class="row"
                                                    >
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
                                                <div
                                                    v-if="editable"
                                                    class="col-1 text-end"
                                                >
                                                    <button
                                                        class="btn btn-sm btn-danger"
                                                        title="Element löschen"
                                                        @click.stop="
                                                            deleteItem(blockIndex, itemIndex)
                                                        "
                                                    >
                                                        <span class="mdi mdi-delete" />
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <DetailsPane
                                            v-if="item.editing == true"
                                            :key="
                                                treeState +
                                                blockIndex +
                                                '_' +
                                                itemIndex +
                                                '_' +
                                                (item.editing ? 1 : 2)
                                            "
                                            :service="service"
                                            :element="item"
                                            :agenda-mode="agendaMode"
                                            :markers="markers"
                                            @unfocus="cancelEditing($event, blockIndex, itemIndex)"
                                        />
                                        <div
                                            v-if="editable"
                                            class="insert-zone"
                                        >
                                            <div class="insert-zone__line" />
                                            <LiturgyInsertMenu
                                                @insert="addItem(blockIndex, $event, itemIndex + 1)"
                                            />
                                        </div>
                                    </div>
                                </template>
                            </draggable>
                            <div
                                v-if="editable && !block.items.length"
                                class="liturgy-block__empty"
                            >
                                <div class="text-muted mb-2">Dieser Abschnitt ist noch leer.</div>
                                <LiturgyInsertMenu
                                    label="Element einfügen"
                                    @insert="addItem(blockIndex, $event, 0)"
                                />
                            </div>
                        </div>
                    </div>
                </template>
            </draggable>
            <div
                v-if="editable && blocks.length"
                class="insert-zone insert-zone--section insert-zone--section-end"
            >
                <div class="insert-zone__line" />
                <button
                    class="btn btn-sm btn-outline-secondary insert-zone__section-button"
                    @click.prevent.stop="addBlock(blocks.length)"
                >
                    <span class="mdi mdi-format-section me-md-1" />
                    <span class="d-none d-md-inline">Abschnitt hier einfügen</span>
                </button>
            </div>
            <div
                v-if="blocks.length > 0 && !agendaMode"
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
            <Modal
                v-if="modalOpen"
                title="Elemente importieren"
                min-height="50vh"
                close-button-label="Importieren"
                cancel-button-label="Abbrechen"
                max-width="800"
                @close="importElements"
                @cancel="modalOpen = false"
            >
                <div v-if="importFrom != null">
                    <FormSelectize
                        v-model="importFrom"
                        :options="sources"
                        :settings="sourceSelectizeSettings"
                    />
                    <div
                        v-if="selectedSource && selectedSource.group === 'Vorlagen'"
                        class="mt-2"
                    >
                        <div v-if="selectedSource.description">
                            {{ selectedSource.description }}
                        </div>
                        <small
                            v-if="selectedSource.source"
                            class="text-muted"
                            >{{ selectedSource.source }}</small
                        >
                    </div>
                </div>
                <div
                    v-else
                    class="text-align: right; width: 100%; color: darkgray;"
                >
                    Importmöglichquellen werden geladen...
                    <span class="mdi mdi-spin mdi-loading" />
                </div>
            </Modal>
        </div>
    </div>
</template>

<script>
import draggable from 'vuedraggable'
import DetailsPane from './DetailsPane.vue'
import Modal from '../../Ui/modals/Modal.vue'
import RichText from '@/components/Ui/elements/RichText.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
import ItemTextStats from '../Elements/ItemTextStats.vue'
import ItemStartingTime from '../Elements/ItemStartingTime.vue'
import LiturgyInsertMenu from '../Elements/LiturgyInsertMenu.vue'
const axios = window.axios
import { typedApi } from '../Types/ApiClient.js'

/** @typedef {import('../Types/LiturgyEditorTypes').LiturgyBlock} LiturgyBlock */
/** @typedef {import('../Types/LiturgyEditorTypes').LiturgyItem} LiturgyItem */

export default {
    name: 'LiturgyTree',
    components: {
        ItemStartingTime,
        ItemTextStats,
        FormSelectize,
        Modal,
        DetailsPane,
        draggable,
        LiturgyInsertMenu,
        RichText,
    },
    provide() {
        const lists = {}

        Object.defineProperty(lists, 'songs', {
            enumerable: true,
            /**
             * Stellt die Liedliste für untergeordnete Komponenten bereit.
             */
            get: () => this.songList,
        })
        Object.defineProperty(lists, 'texts', {
            enumerable: true,
            /**
             * Stellt die Texte für untergeordnete Komponenten bereit.
             */
            get: () => this.texts,
        })
        Object.defineProperty(lists, 'sermons', {
            enumerable: true,
            /**
             * Stellt die Predigten für untergeordnete Komponenten bereit.
             */
            get: () => this.sermons,
        })
        Object.defineProperty(lists, 'ministries', {
            enumerable: true,
            /**
             * Stellt die Mitwirkenden für untergeordnete Komponenten bereit.
             */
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
            /**
             * Standardwert für die Liedzettel-Konfiguration.
             */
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
            /**
             * Standardwert für die Liste der Mitwirkenden.
             */
            default: () => [],
        },
        markers: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    emits: ['update-block-count', 'update-focus'],
    data() {
        const myService = this.service
        const myBlocks = /** @type {import('../Types/LiturgyEditorTypes').LiturgyBlock[]} */ ([
            ...(myService.liturgy_blocks || []),
        ])
        myBlocks.forEach(function (block) {
            block.data_type = 'block'
            block.typeDescription = 'Abschnitt'
            block.editing = false
            block.items.forEach(function (item) {
                item.editing = false
                if (item.data.responsible === undefined || item.data.responsible === null)
                    item.data.responsible = []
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
            sources:
                /** @type {Array<{ id: number, group?: string, description?: string, source?: string }>} */ ([]),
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
    computed: {
        /**
         * Gibt die ausgewählte Importquelle zurück.
         *
         * @returns {{ id: number, group?: string, description?: string, source?: string } | null} Die Importquelle.
         */
        selectedSource() {
            if (!this.importFrom || !this.sources.length) return null
            return this.sources.find((s) => String(s.id) === String(this.importFrom)) || null
        },
    },
    watch: {
        blocks: {
            handler(blocks) {
                this.$emit('update-block-count', blocks.length)
            },
            immediate: true,
        },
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
                    if (Number(block.id) === autoFocusBlock && Number(item.id) === autoFocusItem) {
                        foundBlock = blockIndex
                        foundItem = itemIndex
                    }
                })
            })
            if (foundBlock !== false && foundItem !== false) this.focusItem(foundBlock, foundItem)
        } else {
            if (this.autoFocusBlock) {
                const autoFocusBlock = parseInt(this.autoFocusBlock)
                let foundBlock = /** @type {number | false} */ (false)
                this.blocks.forEach((block, blockIndex) => {
                    if (Number(block.id) === autoFocusBlock) foundBlock = blockIndex
                })
                if (foundBlock !== false) this.focusBlock(foundBlock)
            }
        }
    },
    beforeUnmount() {
        // here we need to do some dirty checking and saving!
    },
    methods: {
        /**
         * Öffnet den Dialog für den Import vorhandener Abläufe.
         *
         * @returns {void}
         */
        openImportModal() {
            this.modalOpen = true
        },
        /**
         * Legt einen neuen Abschnitt an.
         *
         * @param {number | null} insertIndex Einfügeposition, oder null am Ende.
         * @returns {void}
         */
        addBlock(insertIndex = null) {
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
                    if (block.items === undefined || block.items === null) block.items = []
                    block.data_type = 'block'
                    block.typeDescription = 'Abschnitt'
                    block.editing = false
                    if (insertIndex === null || insertIndex >= this.blocks.length) {
                        const blockIndex = this.blocks.push(response.data)
                        this.focusBlock(blockIndex - 1)
                        return
                    }

                    this.blocks.splice(insertIndex, 0, block)
                    this.focusBlock(insertIndex)
                    this.saveState(false)
                })
        },
        /**
         * Löscht einen Abschnitt.
         *
         * @param {number} index Index des Abschnitts.
         * @returns {void}
         */
        deleteBlock(index) {
            const block = /** @type {LiturgyBlock} */ (this.blocks[index])
            typedApi(this.$api)()
                .delete(
                    route('api.liturgy.block.destroy', {
                        block: block.id,
                    }),
                )
                .then(() => {
                    this.blocks.splice(index, 1)
                })
        },
        /**
         * Speichert die Sortierung der Abschnitte und Elemente.
         *
         * @param {boolean} reload Ob die Ansicht danach neu geladen wird.
         * @returns {void}
         */
        saveState(reload = true) {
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
                .then((response) => {
                    if (reload) this.reloadTree(response.data)
                })
        },
        /**
         * Fügt ein neues Element in einen Abschnitt ein.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @param {'Freetext' | 'Psalm' | 'Reading' | 'Sermon' | 'Song'} type Elementtyp.
         * @param {number | null} insertIndex Einfügeposition, oder null am Ende.
         * @returns {void | boolean}
         */
        addItem(blockIndex, type, insertIndex = null) {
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
                        block: /** @type {LiturgyBlock} */ (this.blocks[blockIndex]).id,
                    }),
                    obj,
                )
                .then((response) => {
                    const block = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
                    const item = response.data.item
                    if (item.data.length === 0) item.data = {}
                    if (item.data.responsible === undefined || item.data.responsible === null)
                        item.data.responsible = []
                    if (insertIndex === null || insertIndex >= block.items.length) {
                        const itemIndex = block.items.push(item)
                        this.focusItem(blockIndex, itemIndex - 1)
                        return
                    }

                    block.items.splice(insertIndex, 0, item)
                    this.focusItem(blockIndex, insertIndex)
                    this.saveState(false)
                })
        },
        /**
         * Löscht ein Element aus einem Abschnitt.
         *
         * @param {number} blockIndex Index des Abschnitts.
         * @param {number} itemIndex Index des Elements.
         * @returns {void}
         */
        deleteItem(blockIndex, itemIndex) {
            const block = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
            const item = /** @type {LiturgyItem} */ (block.items[itemIndex])
            typedApi(this.$api)()
                .delete(
                    route('api.liturgy.item.destroy', {
                        item: item.id,
                    }),
                )
                .then(() => {
                    const currentBlock = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
                    currentBlock.items.splice(itemIndex, 1)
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
            const block = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
            if (this.focusedBlock === blockIndex) {
                block.editing = false
                this.focusOff()
            } else {
                this.focusOff()
                block.editing = true
                this.focusedBlock = blockIndex
                this.focusedItem = null
                this.updateFocus(block)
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
            const block = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
            const item = /** @type {LiturgyItem} */ (block.items[itemIndex])
            if (this.focusedBlock === blockIndex && this.focusedItem === itemIndex) {
                item.editing = false
                this.focusOff()
            } else {
                this.focusOff()
                item.editing = true
                this.focusedBlock = blockIndex
                this.focusedItem = itemIndex
                this.updateFocus(item)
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
            let title = ''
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
                case 'psalm':
                    if (item.data.psalm === undefined || item.data.psalm === null) return ''
                    title = item.data.psalm.title || ''
                    if (item.data.psalm.reference) {
                        title = item.data.psalm.reference + ' ' + title
                    }
                    if (item.data.psalm.songbook_abbreviation) {
                        title = item.data.psalm.songbook_abbreviation + ' ' + title
                    } else if (item.data.psalm.songbook) {
                        title = item.data.psalm.songbook + ' ' + title
                    }
                    return title
                case 'sermon':
                    return ''
                case 'reading':
                    return item.data.reference || ''
                case 'song':
                    if (item.data.song === undefined || item.data.song === null) return ''
                    if (item.data.song.song === undefined || item.data.song.song === null) return ''
                    title = item.data.song.song.title || ''
                    if (item.data.song['altEG']) {
                        title = '(EG ' + item.data.song['altEG'] + ') ' + title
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
                const block = /** @type {LiturgyBlock} */ (this.blocks[idx])
                block.data_type = 'block'
                block.typeDescription = 'Abschnitt'
                block.editing = false
                for (const idx2 in block.items) {
                    const item = /** @type {LiturgyItem} */ (block.items[idx2])
                    item.editing = false
                    if (item.data.responsible === undefined || item.data.responsible === null)
                        item.data.responsible = []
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
            let tmp = []
            if (typeof record !== 'string') return ''
            if (record.includes(':')) {
                tmp = record.split(':')
            } else {
                tmp = ['free', record]
            }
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
            if (String(this.importFrom) === '-1') return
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
                if (String(obj.id) === String(item.data['replacement'])) replacerObject = obj
            })
            if (null === replacerObject) item.data['replacement'] = null
            switch (item.data.needs_replacement) {
                case 'funeral':
                    t += 'für eine Bestattung'
                    if (!item.data['replacement']) {
                        error = 'Es ist noch keine Bestattung ausgewählt!'
                        if (this.myService.funerals.length === 0)
                            error += ' Dem Gottesdienst sind keine Bestattungen zugeordnet!'
                    } else {
                        t += ' (' + replacerObject?.buried_name + ')'
                    }
                    break
                case 'baptism':
                    t += 'für eine Taufe'
                    if (!item.data['replacement']) {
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
                    if (!item.data['replacement']) {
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
            if (!item.data['replacement']) return 'badge-danger'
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
                if (
                    editedItem.data.responsible === undefined ||
                    editedItem.data.responsible === null
                )
                    editedItem.data.responsible = []
                const block = /** @type {LiturgyBlock} */ (this.blocks[blockIndex])
                block.items[itemIndex] = editedItem
                editedItem.editing = false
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

.liturgy-tree__surface {
    padding: 1rem 1rem 1.25rem;
    background: rgba(var(--bs-white-rgb), 0.95);
    border: 1px solid rgba(var(--bs-primary-rgb), 0.08);
    border-radius: 1rem;
}

.liturgy-tree__empty {
    padding: 1rem 0 1.4rem;
    text-align: center;
}

.liturgy-tree__empty-copy {
    margin-bottom: 0.65rem;
    color: var(--bs-secondary-color);
}

.liturgy-block-shell + .liturgy-block-shell {
    margin-top: 0.1rem;
}

.liturgy-block {
    border: 1px solid rgba(var(--bs-primary-rgb), 0.08);
    border-radius: 0.9rem;
    padding: 0.65rem 0.8rem;
    margin: 0 0 0.85rem;
    background: rgba(var(--bs-white-rgb), 0.98);
    cursor: pointer;
    transition:
        box-shadow 0.2s ease,
        border-color 0.2s ease,
        transform 0.2s ease;
}

.liturgy-block.focused {
    box-shadow: 0 0.8rem 2rem rgba(var(--bs-primary-rgb), 0.12);
    border-color: rgba(var(--bs-primary-rgb), 0.24);
    transform: translateY(-1px);
}

.liturgy-items-list {
    min-height: 10px;
}

.liturgy-block-title {
    font-weight: bold;
    font-size: 1.15rem;
    color: rgb(145, 45, 125);
}

.liturgy-block__delete-button {
    margin-right: 0.35rem;
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.12s ease;
}

.liturgy-block__empty {
    padding: 0.6rem 0 0.15rem;
    text-align: center;
}

.liturgy-item {
    padding: 0.45rem 0.65rem;
    margin: 0;
    cursor: pointer;
    border: 1px solid transparent;
    border-radius: 0.8rem;
    background: rgba(var(--bs-primary-rgb), 0.02);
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
    box-shadow: 0 0.8rem 1.6rem rgba(var(--bs-primary-rgb), 0.08);
    border-color: rgba(var(--bs-primary-rgb), 0.24);
}

.liturgy-item-shell + .liturgy-item-shell {
    margin-top: 0.15rem;
}

.responsible-list {
    color: gray;
}

.insert-zone {
    position: relative;
    display: flex;
    justify-content: center;
    align-items: center;
    height: 0;
    margin: 0;
    opacity: 0;
    pointer-events: none;
    overflow: visible;
    transition: opacity 0.12s ease;
}

.insert-zone--block {
    margin-top: 0.15rem;
}

.insert-zone--section {
    margin-bottom: 0.15rem;
}

.insert-zone--section-end {
    height: 2rem;
    margin-top: 0.15rem;
}

.insert-zone__line {
    position: absolute;
    inset: 50% 0 auto;
    border-top: 1px dashed rgba(var(--bs-primary-rgb), 0.2);
    transform: translateY(-50%);
}

.insert-zone :deep(.liturgy-insert-menu) {
    position: relative;
    z-index: 1;
    transform: scale(0.96);
    transition: transform 0.12s ease;
}

.insert-zone__section-button {
    position: relative;
    z-index: 1;
    border-radius: 999px;
    background: rgba(var(--bs-white-rgb), 0.96);
    transform: scale(0.96);
    transition:
        transform 0.12s ease,
        background-color 0.12s ease,
        border-color 0.12s ease,
        color 0.12s ease;
}

.insert-zone__section-button:hover,
.insert-zone__section-button:focus {
    background: rgba(var(--bs-primary-rgb), 0.1);
    border-color: rgba(var(--bs-primary-rgb), 0.28);
    color: var(--bs-primary);
}

.liturgy-block:hover > .insert-zone,
.liturgy-block-shell:hover > .insert-zone,
.liturgy-item-shell:hover > .insert-zone,
.liturgy-block:focus-within > .insert-zone,
.liturgy-block-shell:focus-within > .insert-zone,
.liturgy-item-shell:focus-within > .insert-zone {
    opacity: 1;
    pointer-events: auto;
}

.liturgy-tree__surface:hover > .insert-zone--section-end,
.liturgy-tree__surface:focus-within > .insert-zone--section-end {
    opacity: 1;
    pointer-events: auto;
}

.liturgy-block:hover > .insert-zone :deep(.liturgy-insert-menu),
.liturgy-block-shell:hover > .insert-zone .insert-zone__section-button,
.liturgy-item-shell:hover > .insert-zone :deep(.liturgy-insert-menu),
.liturgy-block:focus-within > .insert-zone :deep(.liturgy-insert-menu),
.liturgy-block-shell:focus-within > .insert-zone .insert-zone__section-button,
.liturgy-item-shell:focus-within > .insert-zone :deep(.liturgy-insert-menu) {
    transform: scale(1);
}

.liturgy-tree__surface:hover > .insert-zone--section-end .insert-zone__section-button,
.liturgy-tree__surface:focus-within > .insert-zone--section-end .insert-zone__section-button {
    transform: scale(1);
}

.liturgy-block:hover .liturgy-block__delete-button,
.liturgy-block:focus-within .liturgy-block__delete-button,
.liturgy-item:hover .btn-danger,
.liturgy-item:focus-within .btn-danger {
    opacity: 1;
    pointer-events: auto;
}

.liturgy-item .btn-danger {
    opacity: 0;
    pointer-events: none;
    transition: opacity 0.12s ease;
}

.source-select {
    text-align: left;
}

.ghost-item {
}

.handle {
    cursor: move;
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
