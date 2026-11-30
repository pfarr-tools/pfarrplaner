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
    <div class="mb-2">
        <hr />
        <small @click="open = !open">
            <span
                class="text-bold"
                :class="open ? 'mdi mdi-chevron-down-circle' : 'mdi mdi-chevron-right-circle'"
            />
            Zusätzliche Zeitangaben</small
        >
        <div
            v-if="open"
            class="row"
        >
            <div class="col-sm-6">
                <FormInput
                    v-model="editedElement.data.time"
                    label="Benötigte Zeit"
                    placeholder="MM:SS"
                />
            </div>
            <div class="col-sm-6">
                <FormInput
                    v-model="editedElement.data.wpm"
                    label="Abweichende Geschwindigkeit"
                    help="Worte pro Minute"
                />
            </div>
        </div>
    </div>
</template>

<script>
import FormInput from '../../../Ui/forms/FormInput.vue'

/**
 * @typedef {Object} TimeFieldData
 * @property {string | number} time Benötigte Zeit im Format MM:SS.
 * @property {string | number} wpm Abweichende Lesegeschwindigkeit.
 */

/**
 * @typedef {Object} TimedElement
 * @property {TimeFieldData} data Zeitangaben des Liturgieelements.
 */

export default {
    name: 'TimeFields',
    components: { FormInput },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        element: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        agendaMode: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
    },
    data() {
        const editedElement = /** @type {TimedElement} */ (/** @type {unknown} */ (this.element))
        const data = /** @type {TimeFieldData} */ (
            /** @type {unknown} */ (editedElement['data'] || {})
        )
        data['time'] = data['time'] || ''
        data['wpm'] = data['wpm'] || ''
        editedElement['data'] = data

        return {
            editedElement: editedElement,
            open: Boolean(data['time'] || data['wpm']),
        }
    },
}
</script>

<style scoped></style>
