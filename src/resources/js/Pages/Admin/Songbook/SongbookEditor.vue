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
    <admin-layout title="Liederbuch bearbeiten">
        <template #navbar-left>
            <SaveButton @click="saveSongbook" />
        </template>
        <FormInput
            :model-value="mySongbook.name ?? null"
            label="Titel"
            name="name"
            @update:model-value="mySongbook.name = $event"
        />
        <FormInput
            :model-value="mySongbook.code ?? null"
            label="Kürzel"
            name="code"
            @update:model-value="mySongbook.code = $event"
        />
        <FormInput
            :model-value="mySongbook.isbn ?? null"
            label="ISBN"
            name="isbn"
            @update:model-value="mySongbook.isbn = $event"
        />
        <FormTextarea
            v-model="mySongbook.description"
            label="Beschreibung"
            name="description"
        />
        <div
            v-if="!mySongbook.id"
            class="alert alert-info"
        >
            Du musst das Liederbuch erst einmal speichern, um ein Bild hinzufügen zu können.
        </div>
        <div v-else>
            <FormImageAttacher
                v-model="mySongbook.image"
                :attach-route="route('songbook.cover.attach', { model: mySongbook.id })"
                :detach-route="route('songbook.cover.detach', { model: mySongbook.id })"
                label="Titelbild"
                :handle-paste="true"
            />
        </div>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import FormImageAttacher from '../../../components/Ui/forms/FormImageAttacher.vue'

/**
 * Liederbuchdatensatz mit den vom Editor bearbeiteten Feldern.
 *
 * @typedef {Object} SongbookRecord
 * @property {number|string} [id] Kennung des Liederbuchs.
 * @property {string} [name] Titel des Liederbuchs.
 * @property {string} [code] Kürzel des Liederbuchs.
 * @property {string} [isbn] ISBN des Liederbuchs.
 * @property {string} [description] Beschreibung des Liederbuchs.
 * @property {string|null} image Titelbild des Liederbuchs.
 */

export default {
    name: 'SongbookEditor',
    components: { FormImageAttacher, FormTextarea, FormInput, SaveButton },
    props: {
        songbook: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            mySongbook: /** @type {SongbookRecord} */ (/** @type {unknown} */ (this.songbook)),
        }
    },
    methods: {
        /**
         * Speichert das bearbeitete Liederbuch oder legt ein neues an.
         *
         * @returns {void}
         */
        saveSongbook() {
            /** @type {import('@inertiajs/core').RequestPayload} */
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (this.mySongbook)
            )
            if (this.mySongbook.id) {
                this.$inertia.patch(route('admin.songbook.update', [this.mySongbook.id]), payload)
            } else {
                this.$inertia.post(route('admin.songbooks.store'), payload)
            }
        },
    },
}
</script>

<style scoped></style>
