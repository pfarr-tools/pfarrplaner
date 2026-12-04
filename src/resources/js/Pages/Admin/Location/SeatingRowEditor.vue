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
    <admin-layout :title="'Reihe' + (myRow.title ? ' ' + myRow.title : '') + ' bearbeiten'">
        <template #navbar-left>
            <SaveButton @click="saveRow" />
            <NavButton
                title="Reihe löschen"
                class="ms-1"
                type="danger"
                icon="mdi mdi-delete"
                @click="deleteRow"
            >
                Löschen
            </NavButton>
        </template>
        <SectionSelect
            v-model="myRow.seating_section_id"
            label="Bereich"
            value-key="id"
            :location="locationRecord"
        />
        <FormInput
            :model-value="myRow.title ?? null"
            name="title"
            label="Bezeichnung"
            @update:model-value="myRow.title = $event"
        />
        <FormInput
            :model-value="myRow.seats ?? null"
            name="seats"
            label="Max. Anzahl Sitzplätze"
            @update:model-value="myRow.seats = $event"
        />
        <FormInput
            :model-value="myRow.split ?? null"
            name="split"
            label="Teilmöglichkeit"
            @update:model-value="myRow.split = $event"
        />
        <SeatingSplit
            v-if="myRow.split"
            v-model="myRow"
        />
        <FormGroup
            name="color"
            label="Farbe"
        >
            <input
                v-model="myRow.color"
                type="color"
                class="form-control form-control-color"
            />
        </FormGroup>
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import { fromString } from 'css-color-converter'
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import SeatingSplit from '../../../components/LocationEditor/SeatingSplit.vue'
import SectionSelect from '../../../components/Ui/elements/SectionSelect.vue'

/**
 * Bearbeitbare Sitzreihe mit den vom Formular verwendeten Feldern.
 *
 * @typedef {Object} EditableSeatingRow
 * @property {number|string} [id] Datenbankkennung der Reihe.
 * @property {string} [title] Bezeichnung der Reihe.
 * @property {number|string} [seating_section_id] Zugehöriger Sitzbereich.
 * @property {number|string} [seats] Maximale Anzahl der Sitzplätze.
 * @property {string} [split] Kennzeichen für teilbare Reihen.
 * @property {string} [color] Farbe der Reihe.
 */

export default {
    name: 'SeatingRowEditor',
    components: {
        SectionSelect,
        SeatingSplit,
        SaveButton,
        NavButton,
        FormGroup,
        FormInput,
    },
    props: {
        seatingRow: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        location: {
            type: String,
            default: '',
        },
    },
    data() {
        const myRow = /** @type {EditableSeatingRow} */ (/** @type {unknown} */ (this.seatingRow))
        myRow.color = myRow.color ? fromString(myRow.color).toHexString() : '#000000'

        return {
            myRow,
            locationRecord: /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (this.location)
            ),
        }
    },
    methods: {
        saveRow() {
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (this.myRow)
            )
            if (this.myRow.id) {
                this.$inertia.patch(
                    route(
                        'seatingRow.update',
                        /** @type {Record<string, unknown>} */ (
                            /** @type {unknown} */ (this.myRow.id)
                        ),
                    ),
                    payload,
                )
            } else {
                this.$inertia.post(route('seatingRow.store'), payload)
            }
        },
        deleteRow() {
            if (!confirm('Willst du diese Reihe wirklich aus dem Sitzplan löschen?')) return
            this.$inertia.delete(
                route(
                    'seatingRow.destroy',
                    /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (this.myRow.id)),
                ),
            )
        },
    },
}
</script>

<style scoped></style>
