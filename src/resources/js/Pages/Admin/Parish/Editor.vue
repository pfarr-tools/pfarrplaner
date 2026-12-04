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
    <admin-layout :title="(parish.name || 'Neues Pfarramt') + ' bearbeiten'">
        <template #navbar-left>
            <SaveButton @click="saveParish" />
            <NavButton
                title="Pfarramt löschen"
                class="ms-1"
                type="danger"
                icon="mdi mdi-delete"
                @click="deleteParish"
            >
                Löschen
            </NavButton>
        </template>
        <FormInput
            :model-value="myParish.name ?? null"
            name="name"
            label="Name"
            @update:model-value="myParish.name = $event"
        />
        <FormInput
            :model-value="myParish.code ?? null"
            name="code"
            label="Bezeichnung in DaviP"
            @update:model-value="myParish.code = $event"
        />
        <FormInput
            :model-value="myParish.congregation_name ?? null"
            name="congregation_name"
            label="Name der Teilkirchengemeinde"
            placeholder="Leer lassen, wenn keine Teilkirchengemeinde"
            @update:model-value="myParish.congregation_name = $event"
        />
        <FormInput
            :model-value="myParish.congregation_url ?? null"
            name="congregation_url"
            label="Link zur Teilkirchengemeinde"
            placeholder="Leer lassen, wenn keine Teilkirchengemeinde"
            @update:model-value="myParish.congregation_url = $event"
        />
        <FormInput
            :model-value="myParish.address ?? null"
            name="address"
            label="Straße"
            @update:model-value="myParish.address = $event"
        />
        <FormInput
            :model-value="myParish.zip ?? null"
            name="zip"
            label="Postleitzahl"
            @update:model-value="myParish.zip = $event"
        />
        <FormInput
            :model-value="myParish.city ?? null"
            name="city"
            label="Ort"
            @update:model-value="myParish.city = $event"
        />
        <FormInput
            :model-value="myParish.phone ?? null"
            name="phone"
            label="Telefon"
            @update:model-value="myParish.phone = $event"
        />
        <FormInput
            :model-value="myParish.email ?? null"
            name="email"
            label="E-Mailadresse"
            @update:model-value="myParish.email = $event"
        />
        <FormInput
            :model-value="myParish.assistant ?? null"
            name="assistant"
            label="Assistenz im Büro"
            @update:model-value="myParish.assistant = $event"
        />
        <FormInput
            :model-value="myParish.opening_hours ?? null"
            name="opening_hours"
            label="Öffnungszeiten"
            @update:model-value="myParish.opening_hours = $event"
        />
        <FormTextarea
            v-model="myParish.csv"
            name="csv"
            label="CSV-formatierte Straßeneinträge aus DaviP"
            :rows="15"
        />
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
export default {
    name: 'ParishEditor',
    components: { FormTextarea, FormInput, NavButton, SaveButton },
    props: {
        parish: {
            /** @type {import('vue').PropType<import('./ParishTypes').Parish>} */
            type: Object,
            required: true,
        },
        cities: {
            /** @type {import('vue').PropType<Array<{ id: number | string, name: string }>>} */
            type: Array,

            /**
             * Standardwert für die Liste der Gemeinden.
             */
            default: () => [],
        },
    },
    data() {
        /** @type {import('./ParishTypes').Parish} */
        const myParish = this.parish

        myParish.owningCity = myParish.city_id ?? null
        myParish.csv = myParish.csv || ''
        return {
            myParish,
        }
    },
    methods: {
        saveParish() {
            console.log(this.myParish)
            if (this.myParish.id) {
                this.$inertia.patch(route('admin.parish.update', [this.myParish.id]), this.myParish)
            } else {
                this.$inertia.post(route('admin.parishes.store'), this.myParish)
            }
        },
        deleteParish() {
            if (!confirm('Willst du dieses Pfarramt wirklich löschen?')) return
            this.$inertia.delete(route('admin.parish.destroy', [this.myParish.id]))
        },
    },
}
</script>

<style scoped></style>
