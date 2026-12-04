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
    <div v-if="needsDimissorial">
        <CheckedProcessItem
            v-if="dimissorialRequested || dimissorialReceived"
            :check="dimissorialReceived"
            :positive="'Dimissoriale  erhalten'"
        >
            <template #negative>
                Dimissoriale steht noch aus (beantragt am
                {{ moment(dimissorialRequestedAt).format('DD.MM.YYYY') }})
            </template>
        </CheckedProcessItem>
        <CheckedProcessItem
            v-else
            :check="dimissorialRequested"
            :negative="'Dimissoriale noch nicht beantragt'"
            positive=""
        />
    </div>
</template>

<script>
import CheckedProcessItem from '../Ui/elements/CheckedProcessItem.vue'
export default {
    name: 'DimissorialCheckItem',
    components: { CheckedProcessItem },
    props: {
        parent: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    computed: {
        /**
         * Gibt an, ob für den Gottesdienst ein Dimissoriale benötigt wird.
         *
         * @returns {boolean} Bedarf für ein Dimissoriale.
         */
        needsDimissorial() {
            return /** @type {boolean} */ (this.parent['needs_dimissorial'])
        },
        /**
         * Gibt an, ob das Dimissoriale beantragt wurde.
         *
         * @returns {boolean} Beantragungsstatus.
         */
        dimissorialRequested() {
            return /** @type {boolean} */ (this.parent['dimissorial_requested'])
        },
        /**
         * Gibt an, ob das Dimissoriale eingegangen ist.
         *
         * @returns {boolean} Eingangsstatus.
         */
        dimissorialReceived() {
            return /** @type {boolean} */ (this.parent['dimissorial_received'])
        },
        /**
         * Liefert das Antragsdatum in der von moment erwarteten Form.
         *
         * @returns {string | number | Date | null | undefined} Antragsdatum.
         */
        dimissorialRequestedAt() {
            return /** @type {string | number | Date | null | undefined} */ (
                this.parent['dimissorial_requested']
            )
        },
    },
}
</script>

<style scoped></style>
