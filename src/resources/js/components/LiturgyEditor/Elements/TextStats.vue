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
    <div v-if="text && text.length > 0">
        <small class="form-text text-muted"
            ><span v-if="!timeOnly"
                >{{ text.length.toLocaleString('de-DE') }} Zeichen &middot;
                {{ wordCount().toLocaleString('de-DE') }} Wörter &middot;
                {{ speechTimeLabel || 'Voraussichtliche Redezeit: ' }}</span
            >{{ calculatedSpeechTime() }}</small
        >
    </div>
</template>

<script>
export default {
    name: 'TextStats',
    props: {
        text: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        timeOnly: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        hideHours: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        wpm: {
            /** @type { import('vue').PropType<number | null> } */
            type: Number,
            default: 0,
        },
        speechTimeLabel: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
    },
    methods: {
        /**
         * Zählt die Wörter des Textes.
         *
         * @returns {number} Anzahl der Wörter.
         */
        wordCount() {
            return (this.text || '').trim().split(/\s+/).length
        },
        /**
         * Formatiert eine Zeitangabe im Format HH:MM:SS.
         *
         * @param {number} sec_num Zeit in Sekunden.
         * @returns {string} Formatierte Zeitangabe.
         */
        formatTime(sec_num) {
            const hours = Math.floor(sec_num / 3600)
            const minutes = Math.floor((sec_num - hours * 3600) / 60)
            const seconds = sec_num - hours * 3600 - minutes * 60

            const hoursText = String(hours).padStart(2, '0')
            const minutesText = String(minutes).padStart(2, '0')
            const secondsText = String(seconds).padStart(2, '0')
            return (
                (this.hideHours ? (hours > 0 ? hoursText + ':' : '') : hoursText + ':') +
                minutesText +
                ':' +
                secondsText
            )
        },
        /**
         * Berechnet die voraussichtliche Redezeit.
         *
         * @returns {string} Formatierte Redezeit.
         */
        calculatedSpeechTime() {
            const defaultWPM = 110
            const wpm = this.wpm || defaultWPM
            /** Geschätzte Redezeit in Sekunden. */
            const speechTime = (this.wordCount() / wpm) * 60
            return this.formatTime(Math.floor(speechTime))
        },
    },
}
</script>

<style scoped></style>
