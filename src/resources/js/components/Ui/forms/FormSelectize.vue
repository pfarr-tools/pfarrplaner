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
    <FormGroup
        :id="myId"
        v-slot="field"
        :input-id="`${myId}Input`"
        :label="label"
        :help="help"
        :name="name"
        :pre-label="preLabel"
        :is-checked-item="isCheckedItem"
    >
        <Multiselect
            :id="field.fieldId"
            v-model="myValue"
            :class="{ 'is-invalid': field.error }"
            :options="resolvedOptions"
            :value-prop="resolvedIdKey"
            :label="resolvedTitleKey"
            :track-by="resolvedTitleKey"
            :mode="multiple ? 'tags' : 'single'"
            :placeholder="placeholder"
            :disabled="disabled"
            :can-clear="canClear"
            :can-deselect="canDeselect"
            :searchable="true"
            :name="name"
            :native-support="hasNativeSupport"
            :aria-invalid="field.error ? 'true' : 'false'"
            :aria-describedby="field.describedBy || undefined"
            locale="de"
            :no-results-text="{ de: 'Keine Ergebnisse gefunden', en: 'No results found' }"
            :no-options-text="{ de: 'Die Liste ist leer', en: 'The list is empty' }"
            :groups="isGrouped"
            v-bind="groupProps"
            @change="changed"
        >
            <template
                v-if="$slots['option']"
                #option="slotProps"
            >
                <slot
                    name="option"
                    v-bind="slotProps"
                />
            </template>
            <template
                v-if="$slots['singlelabel']"
                #singlelabel="slotProps"
            >
                <slot
                    name="singlelabel"
                    v-bind="slotProps"
                />
            </template>
            <template
                v-if="$slots['tag']"
                #tag="slotProps"
            >
                <slot
                    name="tag"
                    v-bind="slotProps"
                />
            </template>
        </Multiselect>
    </FormGroup>
</template>

<script>
import FormGroup from './FormGroup.vue'
import Multiselect from '@vueform/multiselect'
import '@vueform/multiselect/themes/default.css'
import { uid } from '../../../libraries/uid'

/**
 * Multiselect settings accepted by the component.
 *
 * @typedef {{
 *     valueField?: string,
 *     labelField?: string,
 *     optgroupField?: string,
 *     optgroupLabelField?: string,
 *     optgroupValueField?: string,
 *     optgroups?: Array<Record<string, unknown>>,
 *     options?: Array<Record<string, unknown>>,
 *     allowEmptyOption?: boolean,
 *     emptyOptionLabel?: string,
 *     [key: string]: unknown
 * }} SelectizeSettings
 */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'FormSelectize',
    components: { FormGroup, Multiselect },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        type: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        name: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        value: {
            type: null,
            default: null,
        },
        modelValue: {
            type: null,
            default: undefined,
        },
        items: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        idKey: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: 'id',
        },
        titleKey: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: 'name',
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        placeholder: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        error: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        settings: {
            /** @type {import('vue').PropType<SelectizeSettings>} */
            type: Object,
            /**
             * Liefert die Standardeinstellungen als leeres Objekt.
             */
            default: () => ({}),
        },
        preLabel: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        multiple: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        canClear: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: true,
        },
        canDeselect: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: true,
        },
        disabled: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        options: {
            type: Array,
            /**
             * Liefert die Standardauswahl als leeres Array.
             */
            default: () => [],
        },
        itemRenderer: {
            /** @type {import('vue').PropType<(...args: unknown[]) => unknown>} */
            type: /** @type {import('vue').PropType<(...args: unknown[]) => unknown>} */ (Function),
            default: null,
        },
        optionRenderer: {
            /** @type {import('vue').PropType<(...args: unknown[]) => unknown>} */
            type: /** @type {import('vue').PropType<(...args: unknown[]) => unknown>} */ (Function),
            default: null,
        },
        isCheckedItem: { type: Boolean },
    },
    emits: ['input', 'update:modelValue'],
    data() {
        const initialValue = this.modelValue !== undefined ? this.modelValue : this.value
        const methods = /** @type {{ normalizeValue: (value: unknown) => unknown }} */ (
            /** @type {unknown} */ (this)
        )
        return {
            myId: this.id || uid(),
            myValue: methods.normalizeValue(initialValue),
        }
    },
    computed: {
        resolvedIdKey() {
            if (this.settings && this.settings.valueField) return this.settings.valueField
            return this.idKey || 'id'
        },
        resolvedTitleKey() {
            if (this.settings && this.settings.labelField) return this.settings.labelField
            return this.titleKey || 'name'
        },
        isGrouped() {
            return !!(this.settings && this.settings.optgroupField)
        },
        /**
         * Liefert die Gruppierungseigenschaften nur für gruppierte Optionen.
         *
         * @returns {{ groupLabel?: string, groupOptions?: string }} Gruppierungsprops des Multiselect.
         */
        groupProps() {
            /** @type {{ groupLabel?: string, groupOptions?: string }} */
            const props = {}
            if (this.isGrouped) {
                props.groupLabel = '_groupLabel'
                props.groupOptions = '_groupOptions'
            }
            return props
        },
        hasNativeSupport() {
            return !!this.name
        },
        /**
         * Options resolved from the configured props and settings.
         *
         * @returns {Array<Record<string, unknown>>}
         */
        resolvedOptions() {
            /** @type {Array<Record<string, unknown>>} */
            let opts = []
            if (this.options && this.options.length > 0)
                opts = /** @type {Array<Record<string, unknown>>} */ (this.options)
            else if (this.items && this.items.length > 0)
                opts = /** @type {Array<Record<string, unknown>>} */ (this.items)
            else if (this.settings?.options) opts = this.settings.options

            if (!this.isGrouped) {
                if (this.settings && this.settings.allowEmptyOption) {
                    const emptyLabel = this.settings.emptyOptionLabel || ''
                    opts = [
                        { [this.resolvedIdKey]: null, [this.resolvedTitleKey]: emptyLabel },
                        ...opts,
                    ]
                }
                return opts
            }

            const settings = /** @type {SelectizeSettings} */ (this.settings || {})
            const {
                optgroupField,
                optgroupLabelField,
                optgroupValueField,
                optgroups = [],
            } = settings
            if (!optgroupField || !optgroupLabelField || !optgroupValueField) return opts
            const groups = optgroups.map((group) => ({
                _groupLabel: group[optgroupLabelField],
                _groupOptions: opts.filter(
                    (item) => item[optgroupField] === group[optgroupValueField],
                ),
            }))

            if (settings.allowEmptyOption) {
                const emptyLabel = this.settings.emptyOptionLabel || ''
                groups.unshift({
                    _groupLabel: '',
                    _groupOptions: [
                        { [this.resolvedIdKey]: null, [this.resolvedTitleKey]: emptyLabel },
                    ],
                })
            }

            return groups
        },
    },
    watch: {
        value(v) {
            this.myValue = this.normalizeValue(v)
        },
        modelValue(v) {
            this.myValue = this.normalizeValue(v)
        },
    },
    methods: {
        /**
         * Normalize an incoming value for the multiselect component.
         *
         * @param {unknown} value Raw model value.
         * @returns {unknown} Normalized value.
         */
        normalizeValue(value) {
            if (this.multiple) return Array.isArray(value) ? value : []
            return value
        },
        /**
         * Emit the value selected in the multiselect.
         *
         * @param {unknown} newVal Selected value.
         * @returns {void}
         */
        changed(newVal) {
            this.$emit('input', newVal)
            this.$emit('update:modelValue', newVal)
        },
    },
}
</script>

<style scoped></style>
