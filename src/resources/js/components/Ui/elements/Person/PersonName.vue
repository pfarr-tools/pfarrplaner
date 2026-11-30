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
    <span>
        <span v-if="lastFirst"
            ><span :class="lastBold ? 'text-bold' : ''">{{ last }}</span
            >, {{ first }}</span
        >
        <span v-else
            >{{ first }} <span :class="lastBold ? 'text-bold' : ''">{{ last }}</span></span
        >
    </span>
</template>

<script>
export default {
    name: 'PersonName',
    props: {
        person: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
        lastFirst: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        lastBold: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },
    data() {
        const person = /** @type {{ first_name?: string, last_name?: string, name?: string }} */ (
            this.person || {}
        )
        /** @type {string[]} Einzelteile des Anzeigenamens. */
        const nameParts = (person['name'] || '').split(' ')

        return {
            first: person['first_name'] || nameParts[0] || '',
            last: person['last_name'] || nameParts[1] || '',
        }
    },
}
</script>

<style scoped></style>
