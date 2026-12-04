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
    <admin-layout :title="adChannelName ? adChannelName + ' bearbeiten' : 'Neuer Werbekanal'">
        <template #navbar-left>
            <SaveButton @click="saveAdChannel" />
            <NavButton
                v-if="adChannelId"
                class="ms-1"
                type="danger"
                title="Werbekanal löschen"
                icon="mdi mdi-delete"
                @click="deleteAdChannel"
            >
                Löschen
            </NavButton>
        </template>
        <FormInput
            :model-value="
                typeof myAdChannel['name'] === 'string' || typeof myAdChannel['name'] === 'number'
                    ? myAdChannel['name']
                    : null
            "
            name="name"
            label="Bezeichnung"
            @update:model-value="myAdChannel['name'] = $event"
        />
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
export default {
    name: 'Editor',
    components: { NavButton, SaveButton, FormInput },
    props: {
        adChannel: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        city: {
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            myAdChannel: this.adChannel || {
                name: '',
                city_id: this.city && typeof this.city === 'object' ? this.city['id'] : null,
            },
        }
    },
    computed: {
        /**
         * Liefert den Bezeichnungstext des Werbekanals für die Kopfzeile.
         *
         * @returns {string} Bezeichnung des Werbekanals.
         */
        adChannelName() {
            const name = this.myAdChannel['name']
            return typeof name === 'string' ? name : ''
        },
        /**
         * Liefert die Kennung des Werbekanals, sofern er gespeichert ist.
         *
         * @returns {string | number | undefined} Kennung des Werbekanals.
         */
        adChannelId() {
            const id = this.myAdChannel['id']
            return typeof id === 'string' || typeof id === 'number' ? id : undefined
        },
    },
    methods: {
        saveAdChannel() {
            if (this.adChannelId !== undefined) {
                this.$inertia.patch(
                    route(
                        'admin.adchannel.update',
                        /** @type {Record<string, unknown>} */ (
                            /** @type {unknown} */ (this.adChannelId)
                        ),
                    ),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.myAdChannel)
                    ),
                )
            } else {
                this.$inertia.post(
                    route('admin.adchannels.store'),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.myAdChannel)
                    ),
                )
            }
        },
        deleteAdChannel() {
            if (!confirm('Willst du diesen Werbekanal wirklich komplett löschen?')) return
            this.$inertia.delete(
                route(
                    'admin.adchannel.destroy',
                    /** @type {Record<string, unknown>} */ (
                        /** @type {unknown} */ (this.adChannelId)
                    ),
                ),
            )
        },
    },
}
</script>

<style scoped></style>
