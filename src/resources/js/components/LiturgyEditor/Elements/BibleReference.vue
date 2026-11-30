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
        class="bible-reference"
        :class="{ 'bible-reference-inline': inline }"
        :title="text"
    >
        <div
            v-if="myPerikope.Bibelstelle"
            :key="myPerikope.Bibelstelle.replaceAll(' ', '_') + 'Text__' + text"
        >
            <span
                v-if="title"
                class="bible-reference__label"
                >{{ title }}</span
            ><a
                v-if="myPerikope.URL"
                :href="myPerikope.URL"
                target="_blank"
                >{{ myPerikope.Bibelstelle }}</a
            ><span v-else>{{ myPerikope.Bibelstelle }} </span>
            <span
                v-if="loading"
                class="mdi mdi-spin mdi-loading"
            />
            <span
                v-if="!loading"
                class="mdi mdi-content-copy"
                title="Klicken, um den Text in die Zwischenablage zu kopieren"
                @click.prevent.stop="copyToClipboard"
            />
        </div>
    </div>
</template>

<script>
const axios = window.axios

export default {
    name: 'BibleReference',
    props: {
        perikope: {
            /** @type {import('vue').PropType<string | { Bibelstelle?: string, URL?: string | null }>} */
            type: [String, Object],
            default: '',
        },
        title: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        inline: {
            type: [Boolean, String],
            default: false,
        },
    },
    data() {
        const myPerikope = /** @type {{ Bibelstelle?: string, URL?: string | null }} */ (
            typeof this.perikope === 'object'
                ? this.perikope
                : { Bibelstelle: this.perikope || '', URL: null }
        )
        if (undefined === myPerikope.Bibelstelle) myPerikope.Bibelstelle = ''

        return {
            text: '',
            reference: /** @type {{ correctedReference?: string }} */ ({}),
            myPerikope,
            loading: true,
        }
    },
    /**
     * Lädt den Text der angezeigten Bibelstelle.
     *
     * @returns {void}
     */
    mounted() {
        if (this.myPerikope.Bibelstelle) {
            axios
                .get(route('bible.text', { reference: this.myPerikope.Bibelstelle }))
                .then((result) => {
                    this.text = result.data.text
                    this.reference = result.data.reference
                    console.log('returned reference')
                    this.loading = false
                })
        }
    },
    methods: {
        /**
         * Kopiert den Bibeltext mit Quellenangabe in die Zwischenablage.
         *
         * @returns {void}
         */
        copyToClipboard() {
            const cb = navigator.clipboard
            cb.writeText(this.text + '\n(' + this.reference.correctedReference + ')').then(() => {})
        },
    },
}
</script>

<style scoped>
.bible-reference.bible-reference-inline,
.bible-reference.bible-reference-inline div {
    display: inline;
}

.bible-reference__label {
    display: inline-block;
    min-width: 2.5rem;
}

.mdi.mdi-spin {
    color: lightgray;
}
.mdi-content-copy {
    color: lightgray;
    display: none;
}
.mdi-content-copy:hover {
    color: gray;
}

.bible-reference:hover .mdi-content-copy {
    display: inline;
}
</style>
