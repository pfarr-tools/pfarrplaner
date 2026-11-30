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
    <button
        class="btn btn-light dropdown-toggle"
        type="button"
        data-bs-toggle="dropdown"
        aria-haspopup="true"
        aria-expanded="false"
        :title="menuData.title"
        @click="toggleMenu"
    >
        <span :class="menuData.icon" /> {{ menuData.title }}
    </button>
</template>

<script>
export default {
    name: 'ReplacementMenuButton',
    props: {
        menu: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    emits: {
        /**
         * Meldet den neuen Sichtbarkeitszustand des Menüs an die Elternkomponente.
         *
         * @param {unknown} show - Sichtbarkeitszustand des Menüs.
         * @returns {boolean} Ob der Zustand gültig ist.
         */
        toggle: (show) => typeof show === 'boolean',
    },
    computed: {
        /**
         * Normalisiert die Menüfelder für Template und Ereignisbehandlung.
         *
         * @returns {{ title: string, icon: string, show: boolean }} Menüdaten mit geklärten Typen.
         */
        menuData() {
            const menu = this.menu
            const title = menu['title']
            const icon = menu['icon']
            return {
                title: typeof title === 'string' ? title : '',
                icon: typeof icon === 'string' ? icon : '',
                show: Boolean(menu['show']),
            }
        },
    },
    methods: {
        toggleMenu() {
            this.$emit('toggle', !this.menuData.show)
        },
    },
}
</script>

<style scoped></style>
