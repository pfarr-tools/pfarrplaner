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
    <div class="fake-table">
        <div
            v-if="collapsedHeader"
            class="d-block d-md-none fake-table-head py-2 px-1"
        >
            {{ collapsedHeader }}
        </div>
        <div class="d-none d-md-block fake-table-head py-2 px-1">
            <div class="row">
                <div
                    v-for="(header, index) in headers"
                    :key="index"
                    :class="'col-md-' + columns[index]"
                >
                    {{ header }}
                </div>
            </div>
        </div>
        <div class="fake-table-body">
            <slot />
        </div>
    </div>
</template>

<script>
export default {
    name: 'FakeTable',
    props: {
        /** Spaltenbreiten der Kopfzeile als Anzahl der Bootstrap-Spalten. */
        columns: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        /** Beschriftungen der Spaltenköpfe. */
        headers: {
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        /** Zusammengefasste Kopfzeile für schmale Bildschirme. */
        collapsedHeader: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
    },
}
</script>

<style scoped></style>
