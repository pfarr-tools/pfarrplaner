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
    <admin-layout :title="myTeam.name || 'Neues Team'">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                @click="saveTeam"
            >
                <span class="d-inline d-md-none mdi mdi-content-save"></span>
                <span class="d-none d-md-inline">Speichern</span>
            </button>
            <button
                v-if="myTeam.id"
                class="btn btn-danger ms-1"
                @click="deleteTeam"
            >
                <span class="d-inline d-md-none mdi mdi-account-multiple-minus"></span>
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>
        <card>
            <card-body>
                <form-input
                    name="name"
                    v-model="myTeam.name"
                    label="Bezeichnung"
                    autofocus
                />
                <form-selectize
                    name="city_id"
                    v-model="myTeam.city_id"
                    label="Kirchengemeinde"
                    :options="cities"
                />
                <people-select
                    name="users"
                    v-model="myTeam.users"
                    :people="users"
                    label="Mitglieder"
                    :city="{ id: myTeam.city_id }"
                />
            </card-body>
        </card>
    </admin-layout>
</template>

<script>
import Card from '../../components/Ui/cards/card.vue'
import CardBody from '../../components/Ui/cards/cardBody.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
export default {
    name: 'TeamEditor',
    components: { PeopleSelect, FormSelectize, FormInput, CardBody, Card },
    props: ['team', 'cities', 'users'],
    data() {
        return {
            myTeam: this.team,
        }
    },
    methods: {
        saveTeam() {
            if (this.myTeam.id) {
                this.$inertia.patch(route('admin.team.update', this.myTeam.id), this.myTeam)
            } else {
                this.$inertia.post(route('admin.teams.store'), this.myTeam)
            }
        },
        deleteTeam() {
            if (confirm('Willst du dieses Team wirklich löschen?'))
                this.$inertia.delete(route('admin.team.destroy', this.team.id))
        },
    },
}
</script>

<style scoped></style>
