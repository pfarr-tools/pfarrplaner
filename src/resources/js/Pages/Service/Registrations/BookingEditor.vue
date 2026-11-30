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
            serviceInfo.titleText +
            ' am ' +
            moment(serviceInfo.date).locale('de').format('DD.MM.YYYY') +
            ' um ' +
            moment(serviceInfo.date).locale('de').format('HH:mm') +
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
                :model-value="record.name ?? null"
                name="name"
                label="Nachname"
                required
                @update:model-value="record.name = $event"
            />
            <FormInput
                :model-value="record.first_name ?? null"
                name="first_name"
                label="Vorname"
                @update:model-value="record.first_name = $event"
            />
            <FormTextarea
                v-model="record.contact"
                name="contact"
                label="Kontaktdaten"
                required
            />
            <FormInput
                :model-value="record.email ?? null"
                name="email"
                label="E-Mailadresse"
                @update:model-value="record.email = $event"
            />
            <FormInput
                :model-value="record.number ?? null"
                name="number"
                label="Anzahl Personen"
                type="number"
                @update:model-value="record.number = $event"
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
                :model-value="record.fixed_seat ?? null"
                name="fixed_seat"
                label="Fester Sitzplatz"
                placeholder="z.B. 1 für ganze Reihe 1, 1A für Platz 1A"
                @update:model-value="record.fixed_seat = $event"
            />
            <FormInput
                :model-value="record.override_seats ?? null"
                name="override_seats"
                label="Abweichende Platzzahl an diesem Platz"
                type="number"
                @update:model-value="record.override_seats = $event"
            />
            <FormInput
                :model-value="record.override_split ?? null"
                name="override_split"
                label="Abweichende Aufteilung der betroffenen Reihe"
                @update:model-value="record.override_split = $event"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'

/**
 * Gottesdienst, für den die Anmeldung erfasst wird.
 *
 * @typedef {Object} ServiceInfo
 * @property {string} [titleText] Angezeigter Titel des Gottesdienstes.
 * @property {string} [date] Datum und Uhrzeit des Gottesdienstes.
 */

/**
 * Anmeldung mit den Feldern der manuellen Platzierung.
 *
 * @typedef {Object} BookingRecord
 * @property {number|string} [id] Kennung der Anmeldung.
 * @property {string} [name] Nachname.
 * @property {string} [first_name] Vorname.
 * @property {string} [contact] Kontaktdaten.
 * @property {string} [email] E-Mail-Adresse.
 * @property {number|string} [number] Anzahl Personen.
 * @property {string} [fixed_seat] Fester Sitzplatz.
 * @property {number|string} [override_seats] Abweichende Platzzahl.
 * @property {string} [override_split] Abweichende Aufteilung der Reihe.
 */

export default {
    name: 'BookingEditor',
    components: { FormTextarea, FormInput, SaveButton },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
        booking: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        return {
            record: /** @type {BookingRecord} */ (/** @type {unknown} */ (this.booking)),
            serviceInfo: /** @type {ServiceInfo} */ (/** @type {unknown} */ (this.service)),
        }
    },
    methods: {
        /**
         * Speichert die Anmeldung neu oder aktualisiert sie.
         *
         * @returns {void}
         */
        register() {
            if (this.record.id) {
                this.$inertia.patch(
                    route('booking.update', [this.record.id]),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.record)
                    ),
                )
            } else {
                this.$inertia.post(
                    route('booking.store'),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.record)
                    ),
                )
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
