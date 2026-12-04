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
            ><span class="mdi mdi-timer" />
            <span :class="speechTime == '00:00' ? 'warning' : ''">{{ speechTime }}</span></small
        >
    </div>
</template>

<script>
/**
 * Berechnet die Redezeit eines Ablaufelements in Sekunden.
 *
 * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} item Ablaufelement.
 * @param {import('../Types/LiturgyEditorTypes').Service} service Gottesdienst.
 * @param {boolean} rounded Ob auf 30 Sekunden gerundet wird.
 * @param {number} wpm Standardlesegeschwindigkeit in Wörtern pro Minute.
 * @returns {number} Redezeit in Sekunden.
 */
export function speechTimeInSeconds(item, service, rounded, wpm) {
    /**
     * Ermittelt die Nummern der zu singenden Strophen.
     *
     * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} song Liedelement.
     * @returns {string[]} Nummern der zu singenden Strophen.
     */
    function getVersesToDisplay(song) {
        const range = song.data.verses
        /** @type {string[]} */
        const verses = []
        if (song.data.song === undefined) return []
        if (song.data.song.song === undefined) return []
        if (null === range || undefined === range || range === '') {
            song.data.song.song.verses.forEach((v) => verses.push(String(v.number)))
            return verses
        }
        range.split('+').forEach(function (subRange) {
            if (subRange.indexOf('-') >= 0) {
                const tmp = subRange.split('-')
                if (tmp[0] !== '' && tmp[1] !== '') {
                    if (!Number.isNaN(Number(tmp[0])) && !Number.isNaN(Number(tmp[1]))) {
                        for (let i = parseInt(tmp[0] ?? ''); i <= parseInt(tmp[1] ?? ''); i++)
                            verses.push(i.toString())
                    }
                } else if (tmp[0] !== '') {
                    verses.push(tmp[0] ?? '')
                }
            } else {
                if (subRange !== '') verses.push(subRange)
            }
        })
        return verses
    }
    /**
     * Erzeugt den zitierfähigen Text eines Liedelements.
     *
     * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} song Liedelement.
     * @returns {string} Zitierfähiger Text.
     */
    function quotableSongText(song) {
        const songDetail = song.data.song?.song
        if (!songDetail) return ''
        let text = ''
        getVersesToDisplay(song).forEach(function (verseNumber) {
            songDetail.verses.forEach(function (verse) {
                if (String(verse.number) === verseNumber) {
                    if (verse.refrain_before) text += '<p>' + String(songDetail.refrain) + '</p>'
                    text +=
                        '<p>' +
                        (verse.number !== '' && verse.number !== 0 ? verse.number + '. ' : '') +
                        verse.text +
                        '</p>'
                    if (verse.refrain_after) text += '<p>' + String(songDetail.refrain) + '</p>'
                }
            })
        })
        return text
    }
    /**
     * Ermittelt den Text des Ablaufelements.
     *
     * @returns {string} Text des Elements.
     */
    function getItemText() {
        switch (item.data_type) {
            case 'freetext':
                if (!item.data || !item.data.description) return ''
                return item.data.description
                    .replaceAll('<p>', '')
                    .replaceAll('</p>', '\r\n')
                    .replaceAll('<br>', '\n')
                    .replaceAll('<br />', '\n')
                    .replaceAll('<br/>', '\n')
            case 'psalm':
                return item.data.psalm ? item.data.psalm.text || '' : ''
            case 'sermon':
                return service.sermon ? service.sermon.text || '' : ''
            case 'song':
                return quotableSongText(item)
            case 'reading':
                return item.data
                    ? item.data.fullText || item.data.customText || item.data.text || ''
                    : ''
        }
        return ''
    }
    const typeWpm =
        item.data_type === 'song'
            ? 40
            : ['psalm', 'reading'].includes(item.data_type)
              ? 90
              : item.data_type === 'freetext' && item.title === 'Ehr sei dem Vater'
                ? 40
                : wpm || 140
    const effectiveWpm = Number(item.data.wpm || typeWpm)
    const words = getItemText().trim().split(/\s+/).length
    const seconds = Math.floor((words / effectiveWpm) * 60)
    return rounded ? Math.ceil(seconds / 30) * 30 : seconds
}

export default {
    name: 'ItemTextStats',
    components: {},
    props: {
        item: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').LiturgyItem>} */
            type: Object,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {import('../Types/LiturgyEditorTypes').LiturgyPageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        return {
            rounded: pageProps.settings.liturgy_times_rounded ? true : false,
            wpm: pageProps.settings.wpm || 110,
        }
    },
    computed: {
        /**
         * Gibt die Anzeige der voraussichtlichen Redezeit zurück.
         *
         * @returns {string} Formatierte Redezeit.
         */
        speechTime() {
            return this.item.data.time || this.calculatedSpeechTime()
        },
    },
    methods: {
        /**
         * Ermittelt den Text des bearbeiteten Elements.
         *
         * @returns {string} Text des Elements.
         */
        getItemText() {
            switch (this.item.data_type) {
                case 'freetext':
                    if (!this.item.data) return ''
                    if (!this.item.data.description) return ''
                    return this.item.data.description
                        .replaceAll('<p>', '')
                        .replaceAll('</p>', '\r\n')
                        .replaceAll('<br>', '\n')
                        .replaceAll('<br />', '\n')
                        .replaceAll('<br/>', '\n')
                case 'psalm':
                    return this.item.data.psalm ? this.item.data.psalm.text || '' : ''
                case 'sermon':
                    return this.service.sermon ? this.service.sermon.text || '' : ''
                case 'song':
                    return this.quotableSongText(this.item)
                case 'reading':
                    return this.item.data
                        ? this.item.data.fullText ||
                              this.item.data.customText ||
                              this.item.data.text ||
                              ''
                        : ''
            }
            return ''
        },
        /**
         * Ermittelt die für das Element gültige Lesegeschwindigkeit.
         *
         * @returns {number} Wörter pro Minute.
         */
        getItemWPM() {
            const typeWpm =
                this.item.data_type === 'song'
                    ? 40
                    : ['psalm', 'reading'].includes(this.item.data_type)
                      ? 90
                      : this.item.data_type === 'freetext' &&
                          this.item.title === 'Ehr sei dem Vater'
                        ? 40
                        : this.wpm || 140
            return Number(this.item.data.wpm || typeWpm)
        },
        /**
         * Ermittelt die Nummern der zu singenden Strophen.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} song Liedelement.
         * @returns {string[]} Nummern der zu singenden Strophen.
         */
        getVersesToDisplay(song) {
            const range = song.data.verses
            /** @type {string[]} */
            const verses = []
            if (song.data.song === undefined) return []
            if (song.data.song.song === undefined) return []
            if (null === range || undefined === range || range === '') {
                song.data.song.song.verses.forEach(function (verse) {
                    verses.push(String(verse.number))
                })
                return verses
            }
            range.split('+').forEach(function (subRange) {
                if (subRange.indexOf('-') >= 0) {
                    const tmp = subRange.split('-')
                    if (tmp[0] !== '' && tmp[1] !== '') {
                        if (!Number.isNaN(Number(tmp[0])) && !Number.isNaN(Number(tmp[1]))) {
                            for (let i = parseInt(tmp[0] ?? ''); i <= parseInt(tmp[1] ?? ''); i++) {
                                verses.push(i.toString())
                            }
                        }
                    } else if (tmp[0] !== '') {
                        verses.push(tmp[0] ?? '')
                    }
                } else {
                    if (subRange !== '') verses.push(subRange)
                }
            })
            return verses
        },
        /**
         * Erzeugt den zitierfähigen Text eines Liedelements.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgyItem} song Liedelement.
         * @returns {string} Zitierfähiger Text.
         */
        quotableSongText(song) {
            const songDetail = song.data.song?.song
            if (!songDetail) return ''
            let text = ''
            this.getVersesToDisplay(song).forEach(function (verseNumber) {
                songDetail.verses.forEach(function (verse) {
                    if (String(verse.number) === verseNumber) {
                        if (verse.refrain_before) {
                            text = text + '<p>' + String(songDetail.refrain) + '</p>'
                        }
                        text =
                            text +
                            '<p>' +
                            (verse.number !== '' && verse.number !== 0 ? verse.number + '. ' : '') +
                            verse.text +
                            '</p>'
                        if (verse.refrain_after) {
                            text = text + '<p>' + String(songDetail.refrain) + '</p>'
                        }
                    }
                })
            })
            return text
        },
        /**
         * Zählt die Wörter des Elements.
         *
         * @returns {number} Anzahl der Wörter.
         */
        wordCount() {
            return this.getItemText().trim().split(/\s+/).length
        },
        /**
         * Formatiert eine Zeitangabe im Format H:MM:SS.
         *
         * @param {number} sec_num Zeit in Sekunden.
         * @returns {string} Formatierte Zeitangabe.
         */
        formatTime(sec_num) {
            const hours = Math.floor(sec_num / 3600)
            const minutes = Math.floor((sec_num - hours * 3600) / 60)
            const seconds = sec_num - hours * 3600 - minutes * 60

            const hoursText = hours ? hours + ':' : ''
            const minutesText = String(minutes).padStart(2, '0')
            const secondsText = String(seconds).padStart(2, '0')
            return hoursText + minutesText + ':' + secondsText
        },
        /**
         * Berechnet die Redezeit des Elements in Sekunden.
         *
         * @returns {number} Redezeit in Sekunden.
         */
        speechTimeInSeconds() {
            const seconds = Math.floor((this.wordCount() / this.getItemWPM()) * 60)
            return this.rounded ? Math.ceil(seconds / 30) * 30 : seconds
        },
        /**
         * Formatiert die voraussichtliche Redezeit.
         *
         * @returns {string} Formatierte Redezeit.
         */
        calculatedSpeechTime() {
            return this.formatTime(this.speechTimeInSeconds())
        },
    },
}
</script>

<style scoped>
.fa {
    color: lightgray;
}

span.warning {
    background-color: yellow;
}
</style>
