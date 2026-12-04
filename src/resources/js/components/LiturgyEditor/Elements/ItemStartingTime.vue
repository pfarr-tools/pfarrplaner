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
    <div>
        <small
            ><span
                class="mdi"
                :class="start == '00:00' ? 'mdi-timer' : 'mdi-clock'"
            />
            {{ formatTime(startingTime(), start == '00:00') }} {{ start == '00:00' ? '' : 'Uhr' }}
        </small>
    </div>
</template>

<script>
import { speechTimeInSeconds } from './ItemTextStats.vue'

export default {
    name: 'ItemStartingTime',
    props: {
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        item: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').LiturgyElement>} */
            type: Object,
            required: true,
        },
        start: {
            type: String,
            default: '',
        },
    },
    methods: {
        /**
         * Berechnet die Startzeit des Ablaufelements.
         *
         * @returns {number} Startzeit in Sekunden.
         */
        startingTime() {
            let found = false
            let seconds = this.countStarter()
            this.service.liturgy_blocks.forEach((block) => {
                block.items.forEach((item) => {
                    found = found || this.item.id === item.id
                    if (!found) {
                        seconds += this.itemTime(item)
                    }
                })
            })
            return seconds
        },
        /**
         * Ermittelt die Startzeit aus dem Beginn des Gottesdienstes.
         *
         * @returns {number} Startzeit in Sekunden.
         */
        countStarter() {
            let t = this.start || moment(this.service.date).locale('de').format('HH:mm')
            if (t.length === 5) t += ':00'
            return this.parseTimeString(t)
        },
        /**
         * Berechnet die benötigte Zeit eines Ablaufelements.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyElement} item Ablaufelement.
         * @returns {number} Benötigte Zeit in Sekunden.
         */
        itemTime(item) {
            if (item.data?.time) return this.parseTimeString(item.data.time)

            const pageProps =
                /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
                    /** @type {unknown} */ (this.$page.props)
                )
            const rounded = pageProps.settings.liturgy_times_rounded ? true : false
            const wpm = pageProps.settings.wpm || 110
            return speechTimeInSeconds(
                /** @type {import('../Types/LiturgyEditorTypes').LiturgyItem} */ (
                    /** @type {unknown} */ (item)
                ),
                this.service,
                rounded,
                wpm,
            )
        },
        /**
         * Wandelt eine Uhrzeit in Sekunden um.
         *
         * @param {string} s Uhrzeit im Format HH:MM oder HH:MM:SS.
         * @returns {number} Uhrzeit in Sekunden.
         */
        parseTimeString(s) {
            const t = s.split(':')
            switch (t.length) {
                case 3:
                    return (
                        3600 * parseInt(t[0] ?? '', 10) +
                        60 * parseInt(t[1] ?? '', 10) +
                        parseInt(t[2] ?? '', 10)
                    )
                case 2:
                    return 60 * parseInt(t[0] ?? '', 10) + parseInt(t[1] ?? '', 10)
            }
            return parseInt(t[0] ?? '', 10)
        },
        /**
         * Formatiert eine Uhrzeit in Sekunden.
         *
         * @param {number} sec_num Zeit in Sekunden.
         * @param {boolean} showSeconds Ob Sekunden angezeigt werden.
         * @returns {string} Formatierte Uhrzeit.
         */
        formatTime(sec_num, showSeconds) {
            const hours = Math.floor(sec_num / 3600)
            const minutes = Math.floor((sec_num - hours * 3600) / 60)
            const seconds = sec_num - hours * 3600 - minutes * 60

            const hoursText = hours ? hours + ':' : ''
            const minutesText = String(minutes).padStart(2, '0')
            const secondsText = String(seconds).padStart(2, '0')
            return hoursText + minutesText + (showSeconds ? ':' + secondsText : '')
        },
    },
}
</script>

<style scoped>
.fa {
    color: lightgray;
}
</style>
