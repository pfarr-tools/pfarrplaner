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
            <save-button @click="saveRow" />
            <nav-button
                @click="deleteRow"
                title="Reihe löschen"
                class="ms-1"
                type="danger"
                icon="mdi mdi-delete"
                >Löschen</nav-button
            >
        </template>
        <section-select
            label="Bereich"
            value-key="id"
            :location="location"
            v-model="seatingRow.seating_section_id"
        />
        <form-input
            name="title"
            label="Bezeichnung"
            v-model="myRow.title"
        />
        <form-input
            name="seats"
            label="Max. Anzahl Sitzplätze"
            v-model="myRow.seats"
        />
        <form-input
            name="split"
            label="Teilmöglichkeit"
            v-model="myRow.split"
        />
        <SeatingSplit
            v-if="myRow.split"
            v-model="myRow"
        />
        <form-group
            name="color"
            label="Farbe"
        >
            <input
                type="color"
                v-model="myRow.color"
                class="form-control form-control-color"
            />
        </form-group>
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import { fromString } from 'css-color-converter'
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import SeatingLabel from '../../../components/LocationEditor/SeatingLabel.vue'
import SeatingSplit from '../../../components/LocationEditor/SeatingSplit.vue'
import SectionSelect from '../../../components/Ui/elements/SectionSelect.vue'

export default {
    name: 'SeatingRowEditor',
    components: {
        SectionSelect,
        SeatingSplit,
        SeatingLabel,
        SaveButton,
        NavButton,
        FormGroup,
        FormInput,
    },
    props: ['seatingRow', 'location'],
    data() {
        let myRow = this.seatingRow
        myRow.color = myRow.color ? fromString(myRow.color).toHexString() : '#000000'

        return {
            myRow,
        }
    },
    methods: {
        saveRow() {
            if (this.myRow.id) {
                this.$inertia.patch(route('seatingRow.update', this.myRow.id), this.myRow)
            } else {
                this.$inertia.post(route('seatingRow.store'), this.myRow)
            }
        },
        deleteRow() {
            if (!confirm('Willst du diese Reihe wirklich aus dem Sitzplan löschen?')) return
            this.$inertia.delete(route('seatingRow.destroy', this.myRow.id))
        },
    },
}
</script>

<style scoped></style>
