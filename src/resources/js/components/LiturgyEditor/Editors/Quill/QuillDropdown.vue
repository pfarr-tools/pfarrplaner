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
    <div class="dropdown d-inline-block">
        <button
            class="btn btn-sm btn-outline-secondary dropdown-toggle"
            type="button"
            :title="title ?? undefined"
            @click.prevent.stop="toggle"
        >
            <span
                v-if="icon"
                :class="icon"
            />
            {{ myLabel }}
        </button>
        <div
            class="dropdown-menu"
            :class="{ show: t }"
        >
            <template
                v-for="(item, itemKey) in items"
                :key="itemKey"
            >
                <button
                    v-if="item"
                    class="dropdown-item"
                    type="button"
                    @click.prevent.stop="set(item)"
                >
                    {{ itemKey }}
                </button>
            </template>
        </div>
    </div>
</template>

<script>
export default {
    name: 'QuillDropdown',
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        label: {
            type: String,
            default: '',
        },
        icon: {
            type: String,
            default: '',
        },
        items: {
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Objekt.
             */
            default: () => ({}),
        },
        remember: {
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
         * Schaltet das Dropdown um.
         *
         * @returns {void}
         */
        toggle() {
            this.t = !this.t
        },
        /**
         * Übernimmt den ausgewählten Textbaustein.
         *
         * @param {string} e Ausgewählter Textbaustein.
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
