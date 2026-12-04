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
    <admin-layout title="Benutzer zusammenführen'">
        <template #navbar-left>
            <SaveButton
                label="Zusammenführen"
                @click="doJoin"
            />
        </template>
        <FormSelectize
            v-model="record.user2"
            :options="people"
            name="user2"
            :label="'Alle Daten für Benutzer ' + selectedUser.name + ' umschreiben auf:'"
        />
    </admin-layout>
</template>

<script>
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'

/** @typedef {{ id: number | string, name: string, [key: string]: unknown }} JoinUser */

export default {
    name: 'Join',
    components: { SaveButton, FormSelectize },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        people: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const selectedUser = /** @type {JoinUser} */ (/** @type {unknown} */ (this.user))

        return {
            selectedUser,
            record: {
                user1: selectedUser.id,
                user2: '',
            },
        }
    },
    methods: {
        doJoin() {
            this.$inertia.post(route('user.join.finalize', this.record))
        },
    },
}
</script>

<style scoped></style>
