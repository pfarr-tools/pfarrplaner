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
    <span
        class="badge bg-light"
        :style="{ backgroundColor: color ?? undefined }"
        >{{ labelTitle }}</span
    >
</template>

<script>
export default {
    name: 'SeatingLabel',
    props: {
        value: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    computed: {
        /**
         * Liefert die Beschriftung des Sitzplatzes.
         *
         * @returns {unknown} Titel des übergebenen Werts.
         */
        labelTitle() {
            return this.value?.['title']
        },
        /**
         * Ermittelt die Hintergrundfarbe aus dem Sitzplatz oder seinem Sitzbereich.
         *
         * @returns {string | null} Farbe des Sitzplatzes.
         */
        color() {
            const value = this.value
            if (!value) return null
            const rawColor = value['color']
            const color = typeof rawColor === 'string' && rawColor ? rawColor : null
            const section = value['seating_section']
            if (color === null && section !== undefined && section !== null) {
                if (typeof section === 'object' && !Array.isArray(section)) {
                    const sectionData = /** @type {Record<string, unknown>} */ (
                        /** @type {unknown} */ (section)
                    )
                    const sectionColor = sectionData['color']
                    if (typeof sectionColor === 'string' && sectionColor) {
                        return sectionColor
                    }
                }
            }
            return color
        },
    },
}
</script>

<style scoped>
.badge {
    font-size: 1em;
    font-weight: normal;
}
</style>
