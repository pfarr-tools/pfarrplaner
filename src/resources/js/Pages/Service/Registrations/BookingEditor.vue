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
    <admin-layout
        :title="
            'Neue Anmeldung für: ' +
            service.titleText +
            ' am ' +
            moment(service.date).locale('de').format('DD.MM.YYYY') +
            ' um ' +
            moment(service.date).locale('de').format('HH:mm') +
            ' Uhr'
        "
    >
        <template #navbar-left>
            <SaveButton @click="register" />
        </template>
        <form
            class="booking-editor-form"
            @submit.prevent="register"
        >
            <FormInput
                v-model="record.name"
                name="name"
                label="Nachname"
                required
            />
            <FormInput
                v-model="record.first_name"
                name="first_name"
                label="Vorname"
            />
            <FormTextarea
                v-model="record.contact"
                name="contact"
                label="Kontaktdaten"
                required
            />
            <FormInput
                v-model="record.email"
                name="email"
                label="E-Mailadresse"
            />
            <FormInput
                v-model="record.number"
                name="number"
                label="Anzahl Personen"
                type="number"
            />
            <hr />
            <h3>Manuelle Platzierung</h3>
            <p>
                Mit den folgenden Feldern kannst du die automatische Platzierung dieser Person(en)
                verhindern und einen festen Platz zuweisen. Dabei können auch die normale Platzzahl
                oder die automatische Aufteilung einer Reihe überschrieben werden. Lasse diese
                Felder einfach leer, um automatisch eine Position für diese Anmeldung zu finden.
            </p>
            <FormInput
                v-model="record.fixed_seat"
                name="fixed_seat"
                label="Fester Sitzplatz"
                placeholder="z.B. 1 für ganze Reihe 1, 1A für Platz 1A"
            />
            <FormInput
                v-model="record.override_seats"
                name="override_seats"
                label="Abweichende Platzzahl an diesem Platz"
                type="number"
            />
            <FormInput
                v-model="record.override_split"
                name="override_split"
                label="Abweichende Aufteilung der betroffenen Reihe"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'

export default {
    name: 'BookingEditor',
    components: { FormTextarea, FormInput, SaveButton },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: undefined,
        },
        booking: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        return {
            record: this.booking,
        }
    },
    methods: {
        register() {
            if (this.record.id) {
                this.$inertia.patch(route('booking.update', this.record.id), this.record)
            } else {
                this.$inertia.post(route('booking.store'), this.record)
            }
        },
    },
}
</script>

<style scoped>
.booking-editor-form {
    max-width: 48rem;
}
</style>
