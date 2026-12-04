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
    <admin-layout title="KI-Prompt">
        <template #navbar-left>
            <NavButton
                type="primary"
                icon="mdi mdi-copy"
                title="In die Zwischenablage kopieren"
                @click="copyToClipboard"
            >
                Prompt kopieren
            </NavButton>
        </template>
        <FormTextarea
            v-model="myBody"
            label="Vorgeschlagener Prompt"
            :rows="20"
        />
    </admin-layout>
</template>

<script>
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

export default {
    name: 'KIPrompt',
    components: { NavButton, FormTextarea },
    props: {
        prompt: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        return {
            myBody: this.prompt,
        }
    },
    methods: {
        copyToClipboard() {
            const cb = navigator.clipboard
            cb.writeText(this.myBody ?? '').then(() => {})
        },
    },
}
</script>

<style scoped></style>
