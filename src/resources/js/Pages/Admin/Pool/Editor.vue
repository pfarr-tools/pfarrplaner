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
            :model-value="myPool.name ?? null"
            label="Bezeichnung des Pools"
            autofocus
            @update:model-value="myPool.name = $event"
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
            :model-value="myPool.contact ?? null"
            label="Ansprechperson"
            @update:model-value="myPool.contact = $event"
        />
        <FormInput
            :model-value="myPool.office ?? null"
            label="Institution/Amt"
            @update:model-value="myPool.office = $event"
        />
        <FormInput
            :model-value="myPool.phone ?? null"
            label="Telefon"
            @update:model-value="myPool.phone = $event"
        />
        <FormInput
            :model-value="myPool.email ?? null"
            label="E-Mailadresse"
            @update:model-value="myPool.email = $event"
        />
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'

/**
 * @typedef {Object} PoolData
 * @property {number | string | null} [id] Kennung des Pools.
 * @property {string} [name] Bezeichnung des Pools.
 * @property {boolean} [groupable] Gruppierbar im Urlaubsplaner.
 * @property {string} [contact] Ansprechperson.
 * @property {string} [office] Institution oder Amt.
 * @property {string} [phone] Telefonnummer.
 * @property {string} [email] E-Mailadresse.
 * @property {Array<number | string>} [cities] Zugehörige Kirchengemeinden.
 * @property {Array<number | string | { id: number | string }>} [users] Zugehörige Personen.
 */

/**
 * Normalisiert eine Personenauswahl zu einer Kennung.
 *
 * @param {number | string | { id: number | string }} user Ausgewählte Person.
 * @returns {number | string} Kennung der Person.
 */
function userId(user) {
    if (isNaN(Number(user))) {
        return /** @type {{ id: number | string }} */ (user).id
    }
    return /** @type {number | string} */ (user)
}

export default {
    name: 'Editor',
    components: { PeopleSelect, FormSelectize, FormInput, FormCheck },
    props: {
        pool: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        people: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const pool = /** @type {PoolData} */ (this.pool)
        const cities = /** @type {Array<{ id: number | string }>} */ (
            /** @type {unknown} */ (pool['cities'] || [])
        )
        const users = /** @type {Array<{ id: number | string }>} */ (
            /** @type {unknown} */ (pool['users'] || [])
        )

        return {
            myPool: pool.id
                ? {
                      ...pool,
                      cities: cities.map((city) => city.id),
                      users: users.map((user) => user.id),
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
            const payload = {
                ...this.myPool,
                users: /** @type {Array<number | string | { id: number | string }>} */ (
                    this.myPool.users || []
                ).map(userId),
            }
            if (!this.myPool.id) {
                this.$inertia.post(
                    route('admin.pools.store'),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (payload)
                    ),
                )
            } else {
                this.$inertia.patch(
                    route('admin.pool.update', { modelId: this.myPool.id }),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (payload)
                    ),
                )
            }
        },
    },
}
</script>

<style scoped></style>
