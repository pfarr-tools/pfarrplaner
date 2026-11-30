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
    <admin-layout title="Dienstanfrage senden">
        <template #navbar-left>
            <NavButton
                type="primary"
                icon="mdi mdi-email-fast"
                title="Anfrage absenden"
                :disabled="selectedServices.length == 0 && recipients.length == 0"
                @click="sendMessage"
            >
                Senden
            </NavButton>
        </template>
        <div class="row">
            <div class="col-md-6">
                <FormSelectize
                    v-model="myCities"
                    label="Kirchengemeinde"
                    name="cities"
                    :options="cities"
                    multiple
                />
            </div>
            <div class="col-md-6">
                <LocationSelect
                    v-model="myLocations"
                    name="locations"
                    :locations="locations"
                    label="Auf folgende Orte beschränken"
                    multiple
                    @set-location="setLocation"
                />
            </div>
        </div>
        <FormDateRangePicker
            v-model:from="from"
            v-model:to="to"
            label="Gottesdienste von"
        />
        <FormSelectize
            v-model="myMinistry"
            label="Anfrage für folgenden Dienst senden"
            name="ministry"
            :options="myMinistries"
        />
        <div class="form-check mt-2 mb-3">
            <input
                id="onlyOpenServices"
                v-model="onlyOpenServices"
                class="form-check-input"
                type="checkbox"
                :disabled="!myMinistry"
            />
            <label
                class="form-check-label"
                for="onlyOpenServices"
            >
                Nur Gottesdienste ohne Eintrag für diesen Dienst anzeigen
            </label>
            <small
                v-if="!myMinistry"
                class="form-text text-muted d-block"
            >
                Wähle zuerst einen Dienst aus.
            </small>
        </div>

        <div v-if="usersLoading">
            <span class="mdi mdi-spin mdi-loading" /> Mitarbeiterliste wird geladen...
        </div>
        <div v-if="!usersLoading">
            <PeopleSelect
                :key="usersLoaded"
                v-model="recipients"
                label="Empfänger"
                :people="users"
                :teams="myTeams"
                :city="myCityObject ?? null"
            />
        </div>

        <div v-if="servicesLoading">
            <span class="mdi mdi-spin mdi-loading" /> Gottesdienstliste wird geladen...
        </div>
        <FakeTable
            v-if="services.length > 0"
            collapsed-header="Folgende Gottesdienste anfragen"
            :columns="[1, 6, 5]"
            :headers="['', 'Zeit', 'Ort']"
        >
            <div
                v-for="service in services"
                :key="service.id"
                class="row py-1"
            >
                <div class="col-md-1">
                    <input
                        v-model="service.checked"
                        type="checkbox"
                    />
                </div>
                <div class="col-md-6">
                    {{ moment(service.date).locale('de').format('LLLL') }}<br />
                    {{ service.titleText }}
                </div>
                <div class="col-md-5">
                    {{ service.locationText }}
                </div>
            </div>
        </FakeTable>
    </admin-layout>
</template>

<script>
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import FakeTable from '../../../components/Ui/FakeTable.vue'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

export default {
    name: 'Setup',
    components: {
        NavButton,
        PeopleSelect,
        FakeTable,
        LocationSelect,
        FormDateRangePicker,
        FormSelectize,
    },
    props: {
        cities: {
            /** @type {import('vue').PropType<Array<{ id: number }>>} */
            type: Array,
            required: true,
        },
        ministries: {
            /** @type {import('vue').PropType<Record<string, string>>} */
            type: Object,
            required: true,
        },
        locations: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        users: {
            /** @type {import('vue').PropType<import('../../Inputs/Types/PageTypes').UserRecord[]>} */
            type: Array,
            required: true,
        },
        teams: {
            /** @type {import('vue').PropType<Record<string, Array<{ id: number }>>>} */
            type: Object,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const myMinistries = []
        for (const id in this.ministries) {
            myMinistries.push({ id: id, name: this.ministries[id] })
        }

        const firstCity = this.cities[0]
        return {
            from: moment().date(1).add(1, 'month'),
            to: moment().date(1).add(2, 'month').subtract(1, 'day'),
            myMinistries,
            myMinistry: null,
            onlyOpenServices: false,
            myLocations: /** @type {number[]} */ ([]),
            myCities: firstCity ? [firstCity.id] : [],
            services:
                /** @type {Array<{ id: number; checked: boolean; date: string; titleText: string; locationText: string }>} */ ([]),
            apiToken: pageProps.currentUser.data.api_token,
            usersLoading: false,
            usersLoaded: 0,
            servicesLoading: false,
            recipients:
                /** @type {Array<number | import('../../Inputs/Types/PageTypes').UserRecord>} */ ([]),
            emailAddresses: /** @type {Record<number, string>} */ ({}),
            activeTab: 'services',
            message: '',
        }
    },
    computed: {
        selectedServices() {
            /** @type {number[]} */
            const s = []
            for (const key in this.services) {
                const service = this.services[key]
                if (service?.checked) s.push(service.id)
            }
            return s
        },
        myTeams() {
            const teams = this.myCities.flatMap((city) => this.teams[city] || [])
            return teams.filter(
                (team, index, allTeams) =>
                    allTeams.findIndex((otherTeam) => otherTeam.id === team.id) === index,
            )
        },
        myCityObject() {
            return this.cities.find((city) => String(city.id) === String(this.myCities[0]))
        },
    },
    watch: {
        async from() {
            await this.getServices()
        },
        async to() {
            await this.getServices()
        },
        async myCities() {
            await this.getServices()
            await this.getRecipients()
        },
        async myLocations() {
            await this.getServices()
        },
        async myMinistry() {
            await this.getServices()
        },
        async onlyOpenServices() {
            await this.getServices()
        },
    },
    mounted() {
        this.getServices()
        this.getRecipients()
    },
    methods: {
        /**
         * Normalisiert ein Datum auf das ISO-Format.
         *
         * @param {import('dayjs').Dayjs | string} d Datum oder Datumstext.
         * @returns {string} Datum im Format YYYY-MM-DD.
         */
        queryDate(d) {
            return typeof d === 'object'
                ? d.format('YYYY-MM-DD')
                : moment(d, 'DD.MM.YYYY').format('YYYY-MM-DD')
        },
        async getServices() {
            if (!(this.myCities.length && this.from && this.to)) return []
            this.servicesLoading = true
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            this.services = await api
                .post(
                    route('api.report.step', {
                        report: 'ministryRequest',
                        step: 'services',
                        cities: this.myCities,
                        locations: this.myLocations,
                        ministry: this.myMinistry,
                        only_open: this.onlyOpenServices,
                        start: this.queryDate(this.from),
                        end: this.queryDate(this.to),
                    }),
                )
                .then((response) => {
                    for (const key in response.data) {
                        response.data[key]['checked'] = true
                    }
                    this.servicesLoading = false
                    return response.data
                })
        },
        async getRecipients() {
            this.usersLoaded++
            this.$forceUpdate()
        },
        /**
         * Übernimmt die ausgewählten Orte.
         *
         * @param {number[]} e Orts-IDs.
         * @returns {void}
         */
        setLocation(e) {
            this.myLocations = e
        },
        /**
         * Resolve recipient email addresses and send the ministry request.
         *
         * @returns {Promise<void>} Resolves after the request has been submitted or cancelled.
         */
        async sendMessage() {
            const record = {
                services: /** @type {number[]} */ ([]),
                recipients: /** @type {number[]} */ ([]),
                address: /** @type {Record<number, string>} */ ({}),
                ministry: this.myMinistry,
                text: this.message,
            }
            this.services.forEach((service) => {
                if (service.checked) record.services.push(service.id)
            })
            let missingAddress = false
            for (const recipient of this.recipients) {
                const recipientId = typeof recipient === 'object' ? recipient.id : recipient
                const user = this.users.filter((u) => {
                    return u.id === recipientId
                })[0]
                if (user) {
                    const recipient = await this.getRecipientEmail(user)
                    if (!recipient) {
                        missingAddress = true
                        return
                    }
                    record.recipients.push(recipient.id)
                    record.address[recipient.id] = recipient.address
                }
            }
            if (missingAddress) return
            this.$inertia.post(route('reports.render', { report: 'ministryRequest' }), record)
        },
        /**
         * Ask for a missing address and resolve an already registered person.
         *
         * @param {import('../../Inputs/Types/PageTypes').UserRecord} user Empfänger ohne E-Mail-Adresse.
         * @returns {Promise<{id: number, address: string}|null>} Recipient data or cancellation.
         */
        async getRecipientEmail(user) {
            if (user.email) return { id: user.id, address: user.email }

            while (true) {
                const address = window.prompt(
                    'Bitte gib eine E-Mailadresse für ' + user.name + ' an.',
                )
                if (!address) return null

                const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                    /** @type {unknown} */ (this)
                ).$api()
                const response = await api.post(route('api.people.email'), {
                    email: address,
                })
                const existingPerson = response.data.person
                if (!existingPerson) return { id: user.id, address }

                const useExisting = window.confirm(
                    'Die E-Mailadresse gehört bereits ' +
                        '"' +
                        existingPerson.name +
                        '". Soll diese vorhandene Person verwendet werden? Mit „Abbrechen“ kannst du eine andere E-Mailadresse eingeben.',
                )
                if (useExisting) {
                    return { id: existingPerson.id, address: existingPerson.email }
                }
            }
        },
    },
}
</script>

<style scoped></style>
