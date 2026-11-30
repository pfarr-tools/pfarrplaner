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
    <div class="seating-split">
        <table
            v-if="value"
            class="table table-bordered"
        >
            <tr>
                <td :colspan="divisions.length">
                    <span
                        v-for="index in parseInt(String(value['seats']))"
                        :key="'seat-' + index"
                        class="mdi mdi-sofa-single"
                    />
                    ({{ value['seats'] }})
                </td>
            </tr>
            <tr class="split">
                <td
                    v-for="(division, divisionIndex) in divisions"
                    :key="'division-' + divisionIndex"
                >
                    <span
                        v-for="index in parseInt(division)"
                        :key="'division-' + divisionIndex + '-seat-' + index"
                        class="mdi mdi-sofa-single"
                    />
                    ({{ division }})
                </td>
            </tr>
        </table>
    </div>
</template>

<script>
export default {
    name: 'SeatingSplit',
    props: {
        value: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    computed: {
        /**
         * Zerlegt die Sitzplatzangabe in ihre Teilbereiche.
         *
         * @returns {string[]} Beschriftungen der Teilbereiche.
         */
        divisions() {
            const value = this.value
            if (!value) return []
            return String(value['split']).split(',')
        },
    },
}
</script>

<style scoped>
.table-bordered tr td {
    text-align: center;
}
.table-bordered tr.split td:last-child {
    text-align: right;
}
.table-bordered tr.split td:first-child {
    text-align: left;
}
</style>
