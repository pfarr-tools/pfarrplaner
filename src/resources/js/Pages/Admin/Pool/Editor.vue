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
    <admin-layout :title="getTitle()">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                title="Speichern"
                @click="savePool"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" />
                <span class="d-none d-md-inline">Speichern</span>
            </button>
        </template>
        <FormInput
            v-model="myPool.name"
            label="Bezeichnung des Pools"
            autofocus
        />
        <FormCheck
            v-model="myPool.groupable"
            class="mt-2"
            name="groupable"
            label="Gruppierbar im Urlaubsplaner"
        />
        <FormSelectize
            v-model="myPool.cities"
            label="Zugehörige Kirchengemeinden"
            :options="cities"
            multiple
        />
        <PeopleSelect
            v-model="myPool.users"
            label="Zugehörige Personen"
            :people="people"
            multiple
        />
        <hr />
        <p>
            In besonderen Fällen können für einen Pool feste Kontaktinformationen (z.B. Dekanatamt)
            hinterlegt werden. Diese sind dann nicht mit einem Benutzer verknüpft.
        </p>
        <FormInput
            v-model="myPool.contact"
            label="Ansprechperson"
        />
        <FormInput
            v-model="myPool.office"
            label="Institution/Amt"
        />
        <FormInput
            v-model="myPool.phone"
            label="Telefon"
        />
        <FormInput
            v-model="myPool.email"
            label="E-Mailadresse"
        />
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'

export default {
    name: 'Editor',
    components: { PeopleSelect, FormSelectize, FormInput, FormCheck },
    props: {
        pool: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
        cities: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
        people: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
    },
    data() {
        return {
            myPool: this.pool
                ? {
                      ...this.pool,
                      cities: this.pool.cities.map(
                          (/** @type {{ id: number | string }} */ city) => city.id,
                      ),
                      users: this.pool.users.map(
                          (/** @type {{ id: number | string }} */ user) => user.id,
                      ),
                  }
                : {
                      id: null,
                      name: '',
                      groupable: false,
                      contact: '',
                      office: '',
                      phone: '',
                      email: '',
                      cities: [],
                      users: [],
                  },
        }
    },
    methods: {
        getTitle() {
            if (!this.myPool.id) return 'Neuen Pool anlegen'
            return 'Pool "' + this.myPool.name + '" bearbeiten'
        },
        savePool() {
            if (!this.myPool.id) {
                this.$inertia.post(route('admin.pools.store'), {
                    ...this.myPool,
                    users: this.myPool.users.map(
                        (/** @type {number | string | { id: number | string }} */ user) =>
                            isNaN(Number(user))
                                ? /** @type {{ id: number | string }} */ (user).id
                                : user,
                    ),
                })
            } else {
                this.$inertia.patch(route('admin.pool.update', { modelId: this.myPool.id }), {
                    ...this.myPool,
                    users: this.myPool.users.map(
                        (/** @type {number | string | { id: number | string }} */ user) =>
                            isNaN(Number(user))
                                ? /** @type {{ id: number | string }} */ (user).id
                                : user,
                    ),
                })
            }
        },
    },
}
</script>

<style scoped></style>
