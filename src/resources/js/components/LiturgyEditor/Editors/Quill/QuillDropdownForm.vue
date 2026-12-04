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
    <span class="ql-formats quill-dropdown-form">
        <span
            class="ql-picker"
            :class="{ 'ql-expanded': t }"
        >
            <span
                class="ql-picker-label"
                :data-label="title"
                :title="title ?? undefined"
                @click.prevent.stop="toggle($event)"
            >
                <span
                    v-if="icon"
                    :class="icon"
                />
                <span
                    :key="myLabel ?? undefined"
                    style="margin-right: 15px"
                    >{{ myLabel }}</span
                >
                <svg viewBox="0 0 18 18">
                    <polygon
                        class="ql-stroke"
                        points="7 11 9 13 11 11 7 11"
                    />
                    <polygon
                        class="ql-stroke"
                        points="7 7 9 5 11 7 7 7"
                    />
                </svg>
            </span>
            <span class="ql-picker-options">
                <slot />
            </span>
        </span>
    </span>
</template>

<script>
export default {
    name: 'QuillDropdownForm',
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        icon: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        items: {
            /** @type { import('vue').PropType<unknown[] | Record<string, unknown> | null> } */
            type: [Array, Object],
            default: null,
        },
        remember: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },
    emits: ['input'],
    data() {
        return {
            t: false,
            myLabel: this.label,
        }
    },
    methods: {
        /**
         * Schaltet das Dropdown um und verhindert das Standardverhalten.
         *
         * @param {MouseEvent} e Klickereignis.
         * @returns {void}
         */
        toggle(e) {
            e.preventDefault()
            e.stopPropagation()
            this.t = !this.t
        },
        /**
         * Übernimmt die ausgewählte Formatierung.
         *
         * @param {string} e Ausgewählter Wert.
         * @returns {void}
         */
        set(e) {
            this.$emit('input', e)
            if (this.remember) this.myLabel = e
            this.t = false
        },
    },
}
</script>

<style scoped></style>
