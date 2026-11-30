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
    <div class="liturgy-editor-info-pane">
        <div v-if="showable && liturgy['Bezeichnung']">
            <div
                v-if="myService.isAlternateProprium"
                class="alert alert-warning mb-1"
            >
                In den Gottesdiensteinstellungen wurde ein vom normalen Kalender abweichendes
                Proprium festgelegt.
            </div>
            <div v-if="liturgy['Bezeichnung']">
                <div class="row">
                    <div class="col-12 col-md-10 fs-3">
                        <div v-if="liturgy['Bezeichnung']">
                            <b class="fw-bold me-1">{{ liturgy['Bezeichnung'] }}</b>
                            <span
                                v-if="liturgy['Festkreis']"
                                class="badge bg-info"
                                :class="'bg-circle-' + liturgy['CSS-Farbe']"
                                >{{ liturgy['Festkreis'] }} ({{
                                    romanize(liturgy['Lesejahr'] || 0)
                                }})
                            </span>
                        </div>
                    </div>
                    <div class="col-12 col-md-2 text-md-end">
                        <div
                            v-if="
                                showMaterialsButton && Object.keys(liturgy.Links || {}).length > 0
                            "
                            class="dropdown"
                        >
                            <button
                                id="dropdownLinksMenuButton"
                                type="button"
                                data-bs-toggle="dropdown"
                                aria-haspopup="true"
                                aria-expanded="false"
                                title="Links zu Predigthilfen"
                                class="btn btn-light btn-sm mt-1 dropdown-toggle"
                            >
                                <span
                                    data-v-5d98b2c4=""
                                    class="mdi mdi-text"
                                />
                                Materialsammlung
                            </button>
                            <div
                                aria-labelledby="dropdownLinksMenuButton"
                                class="dropdown-menu"
                            >
                                <a
                                    v-if="liturgy.DKJ"
                                    target="_blank"
                                    :href="liturgy.DKJ.URL"
                                    class="dropdown-item"
                                >
                                    <div class="fw-bold">Das Kirchenjahr</div>
                                    <div>{{ liturgy.Bezeichnung }}</div>
                                </a>
                                <a
                                    v-for="(link, linkTitle) in liturgy.Links"
                                    :key="linkTitle"
                                    target="_blank"
                                    :href="link"
                                    class="dropdown-item"
                                >
                                    <div class="fw-bold">
                                        {{ linkTitle.substring(1, linkTitle.indexOf(']')) }}
                                    </div>
                                    <div
                                        v-if="getLinkAuthor(linkTitle)"
                                        class="text-small fst-italic"
                                    >
                                        {{ getLinkAuthor(linkTitle) }}
                                    </div>
                                    <div>{{ getLinkTitle(linkTitle) }}</div>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row">
                    <div class="col-12 col-md-2">
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Wochenspruch)"
                            title="WSp"
                        />
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Psalm)"
                            title="Ps"
                        />
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Predigt)"
                            title="Pr"
                        />
                    </div>
                    <div class="col-12 col-md-2">
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Perikopen?.['Altes Testament'])"
                            title="AT"
                        />
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Perikopen?.['Evangelium'])"
                            title="Ev"
                        />
                        <BibleReference
                            v-bind="perikopeProps(liturgy.Perikopen?.['Epistel'])"
                            title="Ep"
                        />
                    </div>
                    <div class="col-12 col-md-2">
                        <BibleReference
                            v-for="n in 3"
                            :key="'litTextsPerikope' + n"
                            v-bind="perikopeProps(liturgy.Perikopen?.[n])"
                            :title="romanize(n)"
                            :style="{ fontWeight: n == liturgy['Lesejahr'] ? 'bold' : 'normal' }"
                        />
                    </div>
                    <div class="col-12 col-md-2">
                        <BibleReference
                            v-for="n in 3"
                            :key="'litTextsPerikope' + (n + 3)"
                            v-bind="perikopeProps(liturgy.Perikopen?.[n + 3])"
                            :title="romanize(n + 3)"
                            :style="{
                                fontWeight: n + 3 == liturgy['Lesejahr'] ? 'bold' : 'normal',
                            }"
                        />
                    </div>
                    <div class="col-12 col-md-2">
                        <BibleReference
                            v-for="pKey in morePericopes"
                            :key="'litTextsPerikope' + pKey"
                            v-bind="perikopeProps(liturgy.Perikopen?.[pKey])"
                            :title="pKey"
                        />
                    </div>
                    <div class="col-12 col-md-2">
                        <template v-if="liturgy['Lieder']">
                            <div
                                v-for="song in liturgy['Lieder']"
                                :key="`${song.Buch ?? ''}-${song.Nummer ?? ''}`"
                            >
                                {{ song.Buch }} {{ song.Nummer }} {{ song.Titel }}
                            </div>
                        </template>
                    </div>
                </div>
            </div>
            <div
                v-else
                class="row"
            >
                <div class="col-md-8">
                    Für {{ moment(myService.date).locale('de').format('dddd, DD.MM.YYYY') }} sind
                    keine liturgischen Informationen vorhanden.
                </div>
                <div class="col-md-4 text-end">
                    <div class="text-start">
                        <PropriumSelect
                            :model-value="myService.alt_proprium ?? null"
                            label="Proprium auswählen"
                            @update:model-value="updateAlternativeProprium"
                        />
                    </div>
                </div>
            </div>
        </div>
        <template v-if="service.isEditable">
            <FuneralInfoPane
                v-for="funeral in myService.funerals"
                :key="'funeral_info_' + funeral.id"
                :funeral="funeral"
                :service="service"
            />
        </template>
    </div>
</template>

<script>
import BibleReference from '../Elements/BibleReference.vue'
import FuneralInfoPane from './FuneralInfoPane.vue'
import PropriumSelect from '../../ServiceEditor/PropriumSelect.vue'
const axios = window.axios

export default {
    name: 'InfoPane',
    components: { PropriumSelect, FuneralInfoPane, BibleReference },
    props: {
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        showMaterialsButton: {
            type: Boolean,
            default: true,
        },
    },
    data() {
        const liturgy = /** @type {import('../Types/LiturgyEditorTypes').LiturgyInfoPanel} */ (
            /** @type {unknown} */ (this.service.liturgicalInfo)
        )
        const pKeys = /** @type {string[]} */ ([])
        for (const key in liturgy.Perikopen || {}) {
            if (
                Number.isNaN(Number(key)) &&
                !['Altes Testament', 'Evangelium', 'Epistel'].includes(key)
            )
                pKeys.push(key)
        }

        const myService = this.service
        if (undefined === liturgy.Links) liturgy.Links = {}

        return {
            myService,
            liturgy,
            morePericopes: pKeys,
            originalAltDate: this.service['alt_liturgy_date'],
        }
    },
    computed: {
        /**
         * Gibt an, ob liturgische Informationen angezeigt werden können.
         *
         * @returns {boolean} Ob die Informationen sichtbar sind.
         */
        showable() {
            if (!this.liturgy['title'] && this.myService.funerals.length > 0) return false
            return true
        },
    },
    methods: {
        /**
         * Erzeugt BibleReference-Props und lässt eine fehlende Bibelstelle aus.
         *
         * @param {string | { Bibelstelle?: string, URL?: string | null } | undefined} perikope Bibelstelle.
         * @returns {{ perikope?: string | { Bibelstelle?: string, URL?: string | null } }} Props der Bibelstelle.
         */
        perikopeProps(perikope) {
            return perikope === undefined ? {} : { perikope }
        },
        /**
         * Wandelt eine Zahl in römische Ziffern um.
         *
         * @see http://blog.stevenlevithan.com/archives/javascript-roman-numeral-converter
         * @param {string | number} num Zahl, die umgewandelt wird.
         * @returns {string} Römische Darstellung der Zahl.
         */
        romanize(num) {
            if (isNaN(Number(num))) return ''
            const digits = String(+num).split('')
            const key = [
                '',
                'C',
                'CC',
                'CCC',
                'CD',
                'D',
                'DC',
                'DCC',
                'DCCC',
                'CM',
                '',
                'X',
                'XX',
                'XXX',
                'XL',
                'L',
                'LX',
                'LXX',
                'LXXX',
                'XC',
                '',
                'I',
                'II',
                'III',
                'IV',
                'V',
                'VI',
                'VII',
                'VIII',
                'IX',
            ]
            let roman = ''
            let i = 3
            while (i--) roman = (key[+(digits.pop() || '') + i * 10] || '') + roman
            return Array(+digits.join('') + 1).join('M') + roman
        },
        /**
         * Speichert ein abweichendes Proprium für den Gottesdienst.
         *
         * @returns {void}
         */
        /**
         * Übernimmt das gewählte Proprium und speichert die Änderung.
         *
         * @param {string | number | null} value Gewähltes Proprium.
         * @returns {void}
         */
        updateAlternativeProprium(value) {
            this.myService.alt_proprium = /** @type {string | number} */ (
                /** @type {unknown} */ (value)
            )
            this.setAlternativeProprium()
        },
        setAlternativeProprium() {
            const record =
                /** @type {Omit<import('../Types/LiturgyEditorTypes').Service, 'participants'> & { participants?: import('../Types/LiturgyEditorTypes').Person[] }} */ (
                    /** @type {unknown} */ (this.myService)
                )
            delete record.participants
            axios
                .patch(
                    route('service.update', { service: this.myService.slug, format: 'json' }),
                    record,
                )
                .then(() => {
                    window.location.reload()
                })
        },
        /**
         * Entfernt Autor und Kategorie aus der Bezeichnung eines Materialslinks.
         *
         * @param {string} link Linkbezeichnung.
         * @returns {string} Bereinigter Titel.
         */
        getLinkTitle(link) {
            if (link.includes(']')) link = link.substring(link.indexOf(']') + 1).trim()
            if (link.includes('(')) link = link.substring(0, link.indexOf('(')).trim()
            return link
        },
        /**
         * Ermittelt den Autor eines Materialslinks.
         *
         * @param {string} link Linkbezeichnung.
         * @returns {string} Autor des Materials.
         */
        getLinkAuthor(link) {
            if (!link.includes('(')) return ''
            link = link.substring(link.indexOf('(') + 1, link.indexOf(')'))
            if (Number.isNaN(Number(link.substring(0, 1)))) return link
            return ''
        },
    },
}
</script>

<style scoped>
.liturgy-editor-info-pane {
    font-size: 0.8em;
    padding: 0.85rem 1.1rem;
    background: rgba(var(--bs-white-rgb), 0.95);
    border: 1px solid rgba(var(--bs-primary-rgb), 0.08);
    border-radius: 1rem;
}

.bg-circle-white {
    background-color: white !important;
    color: black !important;
    border: solid 1px lightgray;
}

.bg-circle-black {
    background-color: black !important;
    color: white !important;
}

.bg-circle-purple {
    background-color: purple !important;
    color: white !important;
}

.bg-circle-green {
    background-color: green !important;
    color: black !important;
}

.bg-circle-red {
    background-color: red !important;
    color: white !important;
}

.text-small {
    font-size: 0.8em;
}
</style>
