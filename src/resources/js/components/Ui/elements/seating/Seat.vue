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
        class="seat"
        :style="{
            backgroundColor: backgroundColor ?? undefined,
            padding: icon == 'mdi mdi-sofa' ? '1px 30px 1px 30px' : '1px 3px',
            fontWeight: fixedSeat ? 'bold' : 'normal',
            fontStyle: fixedSeat ? 'normal' : 'italic',
        }"
    >
        <span
            class="fa"
            :class="[icon]"
        />
        {{ seatTitle }}
    </div>
</template>

<script>
export default {
    name: 'Seat',
    props: {
        seat: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
        booking: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    computed: {
        /**
         * Liefert die Hintergrundfarbe des Sitzplatzes für die Darstellung.
         *
         * @returns {string | undefined} CSS-Farbe oder undefined ohne Farbe.
         */
        backgroundColor() {
            const color = this.seat?.['color']
            return typeof color === 'string' ? color : undefined
        },
        /**
         * Wählt das Symbol je nach Anzahl der Plätze aus.
         *
         * @returns {string} CSS-Klasse des Symbols.
         */
        icon() {
            const title = this.seat?.['title']
            const seats = this.seat?.['seats']
            return !isNaN(Number(title)) && Number(seats) > 1
                ? 'mdi mdi-sofa'
                : 'mdi mdi-sofa-single'
        },
        /**
         * Liefert den anzuzeigenden Text des Sitzplatzes.
         *
         * @returns {string} Sitzplatzbezeichnung.
         */
        seatTitle() {
            const title = this.seat?.['title']
            return title === null || title === undefined ? '' : String(title)
        },
        /**
         * Gibt an, ob die Buchung einen festen Sitzplatz hat.
         *
         * @returns {boolean} Wahr bei einem festen Sitzplatz.
         */
        fixedSeat() {
            return Boolean(this.booking?.['fixed_seat'])
        },
    },
}
</script>

<style scoped>
div.seat {
    display: inline-block;
    border: solid 1px darkgray;
    border-radius: 0;
    box-shadow: darkgray 0px 0px 1px 1px;
    margin-right: 3px;
    margin-bottom: 3px;
}
</style>
