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
    <div class="form-bible-reference-input">
        <FormGroup
            :id="myId"
            v-slot="field"
            :name="name"
            :input-id="`${myId}Input`"
            :label="label"
            :help="help"
            pre-label="book-bible"
            :required="required"
            :is-checked-item="isCheckedItem"
            :value="currentValue"
        >
            <div class="input-group">
                <div
                    v-if="myOptions.length > 0"
                    class="dropdown"
                >
                    <button
                        ref="sourceToggle"
                        class="btn btn-outline-secondary dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-haspopup="true"
                        aria-expanded="false"
                        title="Vorschlag übernehmen"
                    >
                        <span
                            class="mdi mdi-book-open-variant"
                            aria-hidden="true"
                        />
                        <span class="visually-hidden">Vorschlag übernehmen</span>
                    </button>
                    <div class="dropdown-menu">
                        <button
                            v-for="(option, optionIndex) in myOptions"
                            :key="optionIndex"
                            type="button"
                            class="dropdown-item"
                            @click="setTextFromList(option.id ?? '')"
                        >
                            {{ option.name }}
                        </button>
                    </div>
                </div>
                <input
                    :id="field.fieldId"
                    type="text"
                    class="form-control"
                    :class="{ 'is-invalid': field.error }"
                    :aria-label="label ?? undefined"
                    :aria-invalid="field.error ? 'true' : 'false'"
                    :aria-describedby="field.describedBy || undefined"
                    :name="name ?? undefined"
                    :value="myReference"
                    :disabled="disabled"
                    :required="required"
                    @input="handleInput"
                />
                <div
                    v-if="!noVersion"
                    class="dropdown"
                >
                    <button
                        ref="versionToggle"
                        class="btn btn-outline-secondary dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        {{ myVersion }}
                    </button>
                    <div class="dropdown-menu">
                        <button
                            v-for="(option, optionIndex) in availableVersions"
                            :key="optionIndex"
                            type="button"
                            class="dropdown-item"
                            @click="setVersion(option)"
                        >
                            {{ option }}
                        </button>
                    </div>
                </div>
            </div>
        </FormGroup>
        <div :key="myVersion">
            <small
                v-if="myVersion != 'Eigener Text'"
                class="form-text text-muted mt-0 p-0"
                :title="myBibleText"
            >
                <span
                    v-if="myBibleTextLoading"
                    class="mdi mdi-spin mdi-loading"
                    title="Bibeltext wird geladen..."
                />
                <span v-else>{{ myBibleText }}</span>
                <button
                    v-if="!myBibleTextLoading && myBibleText && clipboard"
                    type="button"
                    class="btn btn-link btn-sm p-0 ms-2 align-baseline"
                    title="Klicken, um den Text in die Zwischenablage zu kopieren"
                    @click.prevent.stop="copyToClipboard"
                >
                    <span
                        class="mdi mdi-content-copy"
                        aria-hidden="true"
                    />
                    <span class="visually-hidden">Text in die Zwischenablage kopieren</span>
                </button>
            </small>
        </div>
    </div>
</template>

<script>
import axios from 'axios'
import FormGroup from './FormGroup.vue'
import __ from 'lodash'
import { uid } from '../../../libraries/uid'

export default {
    name: 'FormBibleReferenceInput',
    components: { FormGroup },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        type: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'text',
        },
        required: {
            type: Boolean,
            default: false,
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        modelValue: {
            /** @type {import('vue').PropType<string | number | null>} */
            type: [String, Number],
            default: undefined,
        },
        value: {
            /** @type {import('vue').PropType<string | number | null>} */
            type: [String, Number],
            default: undefined,
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        placeholder: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        autofocus: Boolean,
        disabled: {
            type: Boolean,
            default: false,
        },
        isCheckedItem: {
            type: null,
            default: false,
        },
        sources: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default() {
                return {}
            },
        },
        clipboard: {
            type: Boolean,
            default: true,
        },
        fullText: {
            type: Boolean,
            default: false,
        },
        version: {
            type: String,
            default: '',
        },
        noVersion: {
            type: Boolean,
            default: false,
        },
        allowOwnVersion: {
            type: Boolean,
            default: false,
        },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        const sources = /** @type {Record<string, string>} */ (this.sources || {})
        const pageProps =
            /** @type {{bible?: {versions?: string[]}, settings?: Record<string, unknown>}} */ (
                this.$page.props
            )

        const myOptions = []
        for (const sourceKey in sources) {
            myOptions.push({ id: sources[sourceKey], name: sourceKey + ': ' + sources[sourceKey] })
        }

        const configuredVersions = pageProps.bible?.versions ?? []
        const availableVersions = [...configuredVersions]
        if (this.allowOwnVersion) {
            availableVersions.push('Eigener Text')
        }

        /** @type {unknown} Benutzereinstellung für die Standardübersetzung. */
        const preferredVersion = pageProps.settings?.['bibleTranslation']
        /** @type {string} Standardübersetzung der aktuellen Person. */
        const defaultVersion =
            typeof preferredVersion === 'string' && configuredVersions.includes(preferredVersion)
                ? preferredVersion
                : (configuredVersions[0] ?? '')

        /** The current Bible reference including its selected translation version. */
        const rawValue = this.modelValue !== undefined ? this.modelValue : this.value
        let myValue = String(rawValue || '')
        if (!myValue.includes('[')) myValue += ' [' + (this.version || defaultVersion) + ']'
        /** @type {string[]} Bestandteile von Referenz und Übersetzung. */
        const parts = myValue.split('[')
        /** @type {string} Gewählte Bibelübersetzung. */
        const myVersion = (parts[1] ?? '').replace(']', '').trim()
        /** @type {string} Bibelreferenz ohne Übersetzungsangabe. */
        const myReference = (parts[0] ?? '').replace(/ $/, '')

        return {
            myId: this.id || uid(),
            myValue,
            myBibleText: '',
            myBibleTextLoading: false,
            myReference,
            myVersion,
            availableVersions,
            myOptions,
        }
    },
    computed: {
        currentValue() {
            return this.modelValue !== undefined ? this.modelValue : this.value
        },
    },
    watch: {
        currentValue(newVal) {
            if (!newVal) {
                this.myValue = ''
                this.myReference = ''
                return
            }
            this.myValue = newVal
            if (!newVal.includes('[')) {
                this.myReference = newVal.trim()
                return
            }
            const parts = newVal.split('[')
            this.myVersion = parts[1].replace(']', '').trim()
            this.myReference = parts[0].replace(/ $/, '')
        },
    },
    mounted() {
        if (this.currentValue) this.bibleText(this)
    },
    methods: {
        bibleText: __.debounce((component) => {
            if (!component.myValue.includes(' ')) return
            if (!component.myValue.includes(',')) return
            if (component.myVersion === 'Eigener Text') {
                return
            }
            component.myBibleText = ''
            component.myBibleTextLoading = true
            axios
                .get(
                    route('bible.text', {
                        reference: component.myReference,
                        version: component.myVersion,
                    }),
                )
                .then((result) => {
                    component.myBibleText = result.data.text
                    component.myReference = result.data.reference
                    component.myBibleTextLoading = false
                    if (component.myReference !== result.data.reference.correctedReference) {
                        component.myReference = result.data.reference.correctedReference
                        component.setNewValue(false)
                    }
                })
        }, 1000),
        copyToClipboard() {
            navigator.clipboard
                ?.writeText(this.myBibleText + ' (' + this.myReference + ')')
                .then(() => {})
        },
        /**
         * Select a Bible reference from the source list.
         *
         * @param {string} id Reference selected by the user.
         * @returns {void}
         */
        setTextFromList(id) {
            this.myReference = id
            this.setNewValue()
            const toggle = /** @type {HTMLElement|undefined} */ (this.$refs['sourceToggle'])
            toggle?.click()
        },
        /**
         * Select a Bible translation version.
         *
         * @param {string} option Version selected by the user.
         * @returns {void}
         */
        setVersion(option) {
            this.myVersion = option
            this.setNewValue()
            const toggle = /** @type {HTMLElement|undefined} */ (this.$refs['versionToggle'])
            toggle?.click()
        },
        setNewValue(fetchBibleText = true) {
            this.myValue = this.myReference + ' [' + this.myVersion + ']'
            this.returnInput()
            if (fetchBibleText) this.bibleText(this)
        },
        /**
         * Update the reference from the text input.
         *
         * @param {Event} e Input event of the reference field.
         * @returns {void}
         */
        handleInput(e) {
            this.myReference = /** @type {HTMLInputElement} */ (e.target).value
            this.setNewValue()
        },
        returnInput() {
            const val = this.fullText
                ? this.myBibleText + ' \n(' + this.myReference + ')'
                : this.myValue
            this.$emit('input', val)
            this.$emit('update:modelValue', val)
        },
    },
}
</script>

<style scoped>
.form-bible-reference-input {
    margin-bottom: 1rem;
}

span.mdi-book-open-variant {
    font-size: 0.9em;
}
</style>
