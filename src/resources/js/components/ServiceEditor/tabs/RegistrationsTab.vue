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
    <div class="reservations-tab">
        <div
            v-if="!myService.registration_active"
            class="alert alert-warning"
        >
            Die Anmeldung für diese Veranstaltung ist momentan nicht aktiv.
        </div>
        <div class="row">
            <div class="col-md-6">
                <FormCheck
                    v-model="myService.needs_reservations"
                    name="needs_reservations"
                    label="Für diese Veranstaltung ist eine Anmeldung notwendig."
                />
                <FormCheck
                    v-model="myService.registration_active"
                    name="registration_active"
                    label="Online-Anmeldung aktiv"
                />
            </div>
            <div class="col-md-6">
                <FormInput
                    v-model="myService.registration_phone"
                    name="registration_phone"
                    label="Nummer für die telefonische Anmeldung"
                />
            </div>
        </div>
        <div class="row">
            <div class="col-md-6">
                <FormDatePicker
                    v-model="myService.registration_online_start"
                    label="Anmeldung online ab"
                    :config="myDatePickerConfig"
                />
            </div>
            <div class="col-md-6">
                <FormDatePicker
                    v-model="myService.registration_online_end"
                    label="Anmeldung online bis"
                    :config="myDatePickerConfig"
                />
            </div>
        </div>
        <FormInput
            v-model="myService.registration_max"
            name="registration_max"
            type="number"
            label="Anmeldungen begrenzen auf maximal"
            help="Leer lassen, um die Anmeldungen nicht zu begrenzen"
        />
        <div
            v-if="myService.location"
            class="row"
        >
            <div class="col-md-4">
                <SectionSelect
                    v-model="myService.exclude_sections"
                    name="exclude_sections"
                    multiple
                    :location="myService.location"
                    label="Folgende Bereiche sperren"
                />
            </div>
            <div class="col-md-4">
                <SeatSelect
                    v-model="myService.exclude_places"
                    name="exclude_places"
                    :location="myService.location"
                    :exclude-sections="myService.exclude_sections"
                    multiple
                    label="Folgende Plätze sperren"
                />
            </div>
            <div class="col-md-4">
                <SeatSelect
                    v-model="myService.reserved_places"
                    name="reserved_places"
                    :location="myService.location"
                    :exclude-sections="myService.exclude_sections"
                    multiple
                    label="Folgende Plätze zurückhalten"
                    :help="'z.B. für ' + sacristanLabel + ', Ordner:in, usw.'"
                />
            </div>
        </div>
        <hr />
        <NavButton
            :href="route('seatfinder', routeParameter(myService.slug))"
            title="Anmeldung hinzufügen"
            type="success"
            icon="mdi mdi-ticket"
        >
            Neue Anmeldung
        </NavButton>
        <a
            class="btn btn-light"
            :href="route('booking.finalize', routeParameter(myService.id))"
            ><span class="mdi mdi-file-pdf-box" /> Anmeldeliste</a
        >
        <div class="bookings mt-3">
            <div
                v-if="myService.bookings.length == 0"
                class="alert alert-info"
            >
                Für diese Veranstaltung gibt es noch keine Anmeldungen.
            </div>
            <div v-else>
                <p v-if="myService.seating.count">
                    <b>Zahl der angemeldeten Personen:</b>
                    {{ myService.seating.count }} (Raumnutzung:
                    {{ Math.round(myService.seating.load) }}%)
                </p>
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Anzahl Personen</th>
                            <th>Kontakt</th>
                            <th>Zeit der Anmeldung</th>
                            <th>Platz*</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(booking, bookingKey) in myService.bookings"
                            :key="bookingKey"
                        >
                            <td>
                                {{ booking.name
                                }}<span v-if="booking.first_name">, {{ booking.first_name }}</span>
                            </td>
                            <td>{{ booking.number }}</td>
                            <td class="booking-contact">
                                <div>{{ booking.contact }}</div>
                                <div v-if="booking.email">
                                    {{ booking.email }}
                                </div>
                            </td>
                            <td>{{ moment(booking.created_at).locale('de').format('LLL') }}</td>
                            <td>
                                <div v-if="myService.seating.list">
                                    <Seat
                                        :seat="seatForBooking(booking)"
                                        :booking="booking"
                                    />
                                    <button
                                        v-if="!booking.fixed_seat"
                                        class="btn btn-sm btn-light"
                                        title="Platz festlegen"
                                        @click.prevent="pinToSeat(booking)"
                                    >
                                        <span class="mdi mdi-pin" />
                                    </button>
                                </div>
                            </td>
                            <td>
                                <NavButton
                                    type="light"
                                    icon="mdi mdi-pencil"
                                    title="Buchung bearbeiten"
                                    class="btn-sm"
                                    :href="route('booking.edit', [booking.id])"
                                    force-icon
                                    force-no-text
                                />
                                <button
                                    class="btn btn-sm btn-danger"
                                    title="Buchung löschen"
                                    @click.prevent="deleteBooking(booking, bookingKey)"
                                >
                                    <span class="mdi mdi-delete" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <small
                    ><b>*</b> <i>Kursiv</i> angegebene Plätze sind vorläufig und können sich noch
                    ändern.</small
                >
            </div>
        </div>
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import DatePickerConfig from '../../Ui/config/DatePickerConfig.js'
import SeatSelect from '../../Ui/elements/SeatSelect.vue'
import Seat from '../../Ui/elements/seating/Seat.vue'
import SectionSelect from '../../Ui/elements/SectionSelect.vue'
import FormDatePicker from '../../Ui/forms/FormDatePicker.vue'
import NavButton from '../../Ui/buttons/NavButton.vue'
const axios = window.axios

/**
 * @typedef {Object} RegistrationBooking
 * @property {number | string} id Kennung der Anmeldung.
 * @property {string} name Nachname der angemeldeten Person.
 * @property {string} [first_name] Vorname der angemeldeten Person.
 * @property {number | string} number Anzahl der angemeldeten Personen.
 * @property {string} [contact] Kontaktangabe.
 * @property {string} [email] E-Mail-Adresse.
 * @property {string | null} created_at Zeitpunkt der Anmeldung.
 * @property {string} code Buchungscode.
 * @property {string | null} [fixed_seat] Fester Sitzplatz der Buchung.
 */

/**
 * @typedef {Object} RegistrationSeating
 * @property {number} count Anzahl der angemeldeten Personen.
 * @property {number} load Auslastung in Prozent.
 * @property {Record<string, string>} list Zuordnung von Buchungscode zu Sitzplatz.
 * @property {Record<string, Record<string, unknown>>} grid Sitzplätze des Raumes.
 */

/**
 * @typedef {Object} RegistrationService
 * @property {boolean} registration_active Online-Anmeldung ist aktiv.
 * @property {boolean} needs_reservations Anmeldung ist notwendig.
 * @property {string | null} registration_phone Telefonnummer für Anmeldungen.
 * @property {string | null} registration_online_start Beginn der Online-Anmeldung.
 * @property {string | null} registration_online_end Ende der Online-Anmeldung.
 * @property {string | null} registration_max Maximale Anzahl der Anmeldungen.
 * @property {Record<string, unknown> | null} location Ort des Gottesdienstes.
 * @property {unknown[]} exclude_sections Gesperrte Bereiche.
 * @property {string | null} exclude_places Gesperrte Plätze.
 * @property {string | null} reserved_places Zurückgehaltene Plätze.
 * @property {string} [excluded_sections] Gesperrte Bereiche als Text.
 * @property {number | string} id Kennung des Gottesdienstes.
 * @property {string} slug Slug des Gottesdienstes.
 * @property {RegistrationBooking[]} bookings Anmeldungen des Gottesdienstes.
 * @property {RegistrationSeating} seating Sitzplatzübersicht.
 */

export default {
    name: 'RegistrationsTab',
    components: {
        NavButton,
        FormDatePicker,
        SectionSelect,
        Seat,
        SeatSelect,
        FormInput,
        FormCheck,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        const myService = /** @type {RegistrationService} */ (this.service)
        DatePickerConfig['format'] = 'DD.MM.YYYY HH:mm'
        return {
            myService: myService,
            myDatePickerConfig: DatePickerConfig,
        }
    },
    computed: {
        /**
         * Localized label for the sacristan role.
         *
         * @returns {string} Role label or an empty string when unavailable.
         */
        sacristanLabel() {
            const labels = /** @type {import('../types').ServiceLabels | undefined} */ (
                this.$page?.props.labels
            )
            return labels?.sacristan ?? ''
        },
    },
    methods: {
        /**
         * Pin a booking to its currently assigned seat.
         *
         * @param {RegistrationBooking} booking Booking to pin.
         * @returns {void}
         */
        pinToSeat(booking) {
            axios
                .post(route('booking.pin', [booking.id]), {
                    service_id: this.myService.id,
                    booking_id: booking.id,
                    fixed_seat: /** @type {string} */ (this.myService.seating.list[booking.code]),
                    override_seats: '',
                    override_split: '',
                })
                .then((_response) => {
                    booking.fixed_seat = /** @type {string} */ (
                        this.myService.seating.list[booking.code]
                    )
                })
        },
        /**
         * Delete a booking after it was removed on the server.
         *
         * @param {RegistrationBooking} booking Booking to remove.
         * @param {number} bookingKey Index of the booking in the list.
         * @returns {void}
         */
        deleteBooking(booking, bookingKey) {
            if (confirm('Soll diese Anmeldung wirklich gelöscht werden?')) {
                axios.delete(route('booking.destroy', [booking.id])).then(() => {
                    this.myService.bookings.splice(bookingKey, 1)
                })
            }
        },
        /**
         * Wandelt einen einzelnen Routenparameter in die vom Helfer erwartete Form um.
         *
         * @param {string | number} value Einzelner Routenparameter.
         * @returns {Parameters<typeof route>[1]} Routenparameter für route().
         */
        routeParameter(value) {
            return /** @type {Parameters<typeof route>[1]} */ (/** @type {unknown} */ (value))
        },
        /**
         * Liefert den Sitzplatz einer Buchung für die Darstellung.
         *
         * @param {RegistrationBooking} booking Buchung mit Sitzplatzzuordnung.
         * @returns {Record<string, unknown>} Sitzplatz der Buchung.
         */
        seatForBooking(booking) {
            const seatCode = /** @type {string} */ (this.myService.seating.list[booking.code])
            return /** @type {Record<string, unknown>} */ (this.myService.seating.grid[seatCode])
        },
        /**
         * Store the titles of the excluded sections on the service.
         *
         * @param {Array<{title: string}>} e Selected sections.
         * @returns {void}
         */
        handleExcludedSectionsInput(e) {
            /** @type {string[]} */
            const items = []
            e.forEach((item) => {
                items.push(item.title)
            })
            this.myService.excluded_sections = items.join(',')
        },
    },
}
</script>

<style scoped>
.booking-contact {
    white-space: pre-line;
}
</style>
