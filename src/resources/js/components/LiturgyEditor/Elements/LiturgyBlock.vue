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
    <div
        class="liturgy-block"
        :class="{ focused: focused }"
        @click="focus"
    >
        <div class="row">
            <div
                class="col-6 liturgy-block-title"
                @click="changeTitle"
            >
                {{ blockData.title }}
            </div>
            <div class="col-6 text-end">
                <button
                    class="btn btn-sm btn-light"
                    title="Freitext hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-text" />
                </button>
                <button
                    class="btn btn-sm btn-light"
                    title="Psalm hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-hands-pray" />
                </button>
                <button
                    class="btn btn-sm btn-light"
                    title="Schriftlesung hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-book-open-variant" />
                </button>
                <button
                    class="btn btn-sm btn-light"
                    title="Predigt hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-microphone" />
                </button>
                <button
                    class="btn btn-sm btn-light"
                    title="Lied hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-music" />
                </button>
                <button
                    class="btn btn-sm btn-light"
                    title="Vorderfinierten Text hinzufügen"
                    @click="addItem"
                >
                    <span class="mdi mdi-text-box" />
                </button>
                <button
                    class="btn btn-sm btn-danger"
                    title="Abschnitt löschen"
                    @click="deleteBlock"
                >
                    <span class="mdi mdi-delete" />
                </button>
            </div>
        </div>
        <draggable
            :list="items"
            item-key="title"
            class="liturgy-items-list"
            group="items"
            @change="updateBlock"
        >
            <template #item="{ element: item }">
                <div class="liturgy-item">
                    <div class="row">
                        <div class="col-8">
                            {{ item.title }}
                        </div>
                        <div class="col-4">
                            <input
                                type="text"
                                class="form-control"
                            />
                        </div>
                    </div>
                </div>
            </template>
        </draggable>
    </div>
</template>

<script>
import draggable from 'vuedraggable'

/**
 * Element eines liturgischen Blocks.
 *
 * @typedef {{ title: string, [key: string]: unknown }} LiturgyItem
 */

/**
 * Bearbeitbarer liturgischer Block.
 *
 * @typedef {{
 *   title?: string | null,
 *   items?: LiturgyItem[],
 *   [key: string]: unknown,
 * }} LiturgyBlockData
 */

export default {
    name: 'LiturgyBlock',
    components: {
        draggable,
    },
    props: {
        block: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        index: {
            /** @type { import('vue').PropType<number | null> } */
            type: Number,
            required: true,
        },
    },
    emits: ['delete-block', 'update-block'],
    data() {
        const blockData = /** @type {LiturgyBlockData} */ (/** @type {unknown} */ (this.block))
        return {
            blockData,
            items: /** @type {LiturgyItem[]} */ (blockData.items || []),
            focused: false,
        }
    },
    methods: {
        focus() {
            this.focused = !this.focused
        },
        deleteBlock() {
            this.$emit('delete-block')
        },
        changeTitle() {
            this.blockData.title = prompt(
                'Wie soll dieser Abschnitt heißen?',
                /** @type {string | undefined} */ (/** @type {unknown} */ (this.blockData.title)),
            )
            this.updateBlock()
        },
        addItem() {
            this.items.push({
                title: 'Neues Element #' + ((this.index ?? 0) + 1) + '.' + (this.items.length + 1),
            })
            this.updateBlock()
        },
        updateBlock() {
            this.blockData.items = this.items
            this.$emit('update-block', this.index, this.blockData)
        },
    },
}
</script>

<style scoped>
.liturgy-block {
    padding: 3px 5px;
    margin: 5px;
    border-top: solid 1px lightgray;
    border-bottom: solid 1px lightgray;
}

.liturgy-block.focused {
    box-shadow: 0 0 5px rgba(81, 203, 238, 1);
    border: 1px solid rgba(81, 203, 238, 1);
}

.liturgy-items-list {
    min-height: 10px;
    background: #eeeeee;
}

.liturgy-block-title {
    font-weight: bold;
    font-size: 1.4em;
    color: rgb(145, 45, 125);
}
.liturgy-item {
    border-top: dotted 1px gray;
    padding: 3px 0;
    margin: 3px 5px;
}
</style>
