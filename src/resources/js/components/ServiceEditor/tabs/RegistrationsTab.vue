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
            :href="route('seatfinder', service.slug)"
            title="Anmeldung hinzufügen"
            type="success"
            icon="mdi mdi-ticket"
        >
            Neue Anmeldung
        </NavButton>
        <a
            class="btn btn-light"
            :href="route('booking.finalize', myService.id)"
            ><span class="mdi mdi-file-pdf-box" /> Anmeldeliste</a
        >
        <div class="bookings mt-3">
            <div
                v-if="service.bookings.length == 0"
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
                            v-for="(booking, bookingKey) in service.bookings"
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
                                <div v-if="service.seating.list">
                                    <Seat
                                        :seat="
                                            service.seating.grid[service.seating.list[booking.code]]
                                        "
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
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
    },
    data() {
        const myService = this.service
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
         * @param {import('../types').Booking} booking Booking to pin.
         */
        pinToSeat(booking) {
            axios
                .post(route('booking.pin', [booking.id]), {
                    service_id: this.service.id,
                    booking_id: booking.id,
                    fixed_seat: this.service.seating.list[booking.code],
                    override_seats: '',
                    override_split: '',
                })
                .then((_response) => {
                    booking.fixed_seat = this.service.seating.list[booking.code]
                })
        },
        /**
         * Delete a booking after it was removed on the server.
         *
         * @param {import('../types').Booking} booking Booking to remove.
         * @param {number | string} bookingKey Index of the booking in the list.
         */
        deleteBooking(booking, bookingKey) {
            if (confirm('Soll diese Anmeldung wirklich gelöscht werden?')) {
                axios.delete(route('booking.destroy', [booking.id])).then(() => {
                    this.myService.bookings.splice(bookingKey, 1)
                })
            }
        },
        /**
         * Store the titles of the excluded sections on the service.
         *
         * @param {Array<{title: string}>} e Selected sections.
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
