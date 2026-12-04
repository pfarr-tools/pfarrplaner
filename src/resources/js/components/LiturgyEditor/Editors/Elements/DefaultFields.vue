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
    <div class="default-fields">
        <FormInput
            id="defaultFieldTitle"
            v-model="editedElement.title"
            label="Titel im Ablaufplan"
        />
        <FormTextarea
            v-if="agendaMode"
            id="agendaInstructions"
            v-model="editedElement.data.agenda_instructions"
            label="Agendarische Hinweise"
        />
        <div
            v-else-if="editedElement.data.agenda_instructions"
            class="agenda-instructions"
        >
            {{ editedElement.data.agenda_instructions }}
        </div>
    </div>
</template>

<script>
import FormInput from '../../../Ui/forms/FormInput.vue'
import FormTextarea from '../../../Ui/forms/FormTextarea.vue'

/**
 * Ablaufelement mit garantiert gesetztem Titel für die Formularbindung.
 *
 * @typedef {import('../../Types/LiturgyEditorTypes').LiturgyItem & { title: string | null }} EditableLiturgyItem
 */

export default {
    name: 'DefaultFields',
    components: { FormTextarea, FormInput },
    props: {
        element: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').LiturgyElement>} */
            type: Object,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        agendaMode: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        const e = /** @type {EditableLiturgyItem} */ (/** @type {unknown} */ (this.element))
        if (e.data === undefined || e.data === null) e.data = { responsible: [] }
        if (e.data.agenda_instructions === undefined || e.data.agenda_instructions === null)
            e.data.agenda_instructions = ''
        return {
            editedElement: e,
        }
    },
}
</script>

<style scoped>
.agenda-instructions {
    font-style: italic;
}
</style>
