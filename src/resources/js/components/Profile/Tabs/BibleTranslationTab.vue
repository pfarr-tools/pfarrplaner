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
    <div class="bible-translation-tab">
        <FormGroup
            id="bibleTranslation"
            v-slot="field"
            name="bibleTranslation"
            input-id="bibleTranslationInput"
            label="Bevorzugte Bibelübersetzung"
            help="Diese Übersetzung wird für neue Bibelstellenangaben und Bibeltexte vorgeschlagen."
        >
            <select
                :id="field.fieldId"
                :value="modelValue"
                name="bibleTranslation"
                class="form-control"
                :aria-describedby="field.describedBy || undefined"
                @change="updateTranslation"
            >
                <option
                    v-for="version in availableVersions"
                    :key="version"
                    :value="version"
                >
                    {{ version }}
                </option>
            </select>
        </FormGroup>
    </div>
</template>

<script>
import FormGroup from '../../Ui/forms/FormGroup.vue'

export default {
    name: 'BibleTranslationTab',
    components: { FormGroup },
    props: {
        modelValue: {
            /** @type {import('vue').PropType<string>} */
            type: String,
            default: '',
        },
        availableVersions: {
            /** @type {import('vue').PropType<string[]>} */
            type: Array,
            /** Liefert eine neue, leere Liste verfügbarer Übersetzungen. */
            default: () => [],
        },
    },
    emits: ['update:modelValue'],
    methods: {
        /**
         * Übernimmt die vom Benutzer gewählte Übersetzung.
         *
         * @param {Event} event Change-Event des Auswahlfeldes.
         * @returns {void}
         */
        updateTranslation(event) {
            const value = /** @type {HTMLSelectElement} */ (event.target).value
            this.$emit('update:modelValue', value)
        },
    },
}
</script>

<style scoped></style>
