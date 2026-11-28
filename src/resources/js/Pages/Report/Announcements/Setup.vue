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
    <admin-layout title="Bekanntgaben erstellen">
        <template v-slot:navbar-left>
            <nav-button
                type="primary"
                icon="mdi mdi-email-fast"
                title="Bekanntgaben erstellen"
                @click="submitForm"
                >Erstellen
            </nav-button>
        </template>
        <template v-slot:before-flash>
            <div
                v-if="servicesLoading || lastServiceLoading"
                class="alert alert-warning"
            >
                Lade Daten, bitte warten...
            </div>
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'announcements' })"
            @submit.prevent="submitForm"
        >
            <form-csrf-token />
            <form-selectize
                label="Kirchengemeinde"
                name="city"
                v-model="myCity"
                :options="cities"
            />
            <div v-if="!servicesLoading && services.length > 0">
                <form-selectize
                    label="Bekanntgaben für den folgenden Gottesdienst erstellen"
                    name="service"
                    :options="services"
                    v-model="myService"
                />
            </div>
            <form-check
                label="Wöchentlich wiederholte Veranstaltungen (nicht Gottesdienste) ausschließen"
                name="excludeRegularWeekly"
                v-model="excludeRegularWeekly"
                class="mb-1"
            />
            <div v-if="!lastServiceLoading && myLastServiceDays.length > 0">
                <form-selectize
                    label="Herzlichen Dank für das Opfer der Gottesdienste vom..."
                    :key="lastServiceDaysLoaded"
                    name="lastService"
                    :options="myLastServiceDays"
                    v-model="myLastServiceDay"
                />
            </div>
            <div v-if="!amountLoading">
                <form-input
                    label="... in Höhe von ..."
                    :key="amountLoaded"
                    name="offerings"
                    v-model="amount"
                />
            </div>
        </form>
    </admin-layout>
</template>

<script>
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormDatePicker from '../../../components/Ui/forms/FormDatePicker.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import FakeTable from '../../../components/Ui/FakeTable.vue'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

export default {
    name: 'Setup',
    props: {
        cities: {
            /** @type {import('vue').PropType<Array<{ id: number }>>} */
            type: Array,
            required: true,
        },
    },
    components: {
        FormCsrfToken,
        FormCheck,
        NavButton,
        FormTextarea,
        FormSelectize,
        FormInput,
    },
    async mounted() {
        await this.getServices()
        await this.getLastServiceDays()
        await this.getAmount()
    },
    computed: {
        currentCity() {
            if (this.myCity) return this.cities.filter((city) => city.id == this.myCity)[0] || null
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            apiToken: pageProps.currentUser.data.api_token,
            myCity: this.cities.length ? this.cities[0].id : null,
            servicesLoading: false,
            servicesLoaded: 0,
            lastServiceLoading: false,
            services: /** @type {Array<{ id: number }>} */ ([]),
            myService: /** @type {number | null} */ (null),
            myLastServiceDays: /** @type {Array<{ id: number }>} */ ([]),
            myLastServiceDay: /** @type {number | null} */ (null),
            lastServiceDaysLoaded: 1,
            amountLoading: false,
            amountLoaded: 1,
            amount: '',
            mixOutlook: false,
            mixOP: false,
            excludeRegularWeekly: true,
        }
    },
    watch: {
        async myCity() {
            await this.getServices()
        },
        async myService() {
            await this.getLastServiceDays()
        },
        async myLastServiceDay() {
            await this.getAmount()
        },
    },
    methods: {
        /**
         * Normalisiert ein Datum auf das ISO-Format.
         *
         * @param {import('dayjs').Dayjs | string} d Datum oder Datumstext.
         * @returns {string} Datum im Format YYYY-MM-DD.
         */
        queryDate(d) {
            return typeof d == 'object'
                ? d.format('YYYY-MM-DD')
                : moment(d, 'DD.MM.YYYY').format('YYYY-MM-DD')
        },
        async getServices() {
            if (!this.myCity) return []
            this.servicesLoading = true
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            this.services = await api
                .post(
                    route('api.report.step', {
                        report: 'announcements',
                        step: 'services',
                        city: this.myCity,
                    }),
                )
                .then((response) => {
                    this.services = response.data.services
                    if (this.services.length) this.myService = this.services[0].id
                    this.servicesLoading = false
                    this.servicesLoaded++
                    return response.data.services
                })
        },
        async getLastServiceDays() {
            if (!this.myCity || !this.myService) return []
            this.lastServiceLoading = true
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            this.myLastServiceDays = await api
                .post(
                    route('api.report.step', {
                        report: 'announcements',
                        step: 'lastServiceDays',
                        city: this.myCity,
                        service: this.myService,
                    }),
                )
                .then((response) => {
                    this.myLastServiceDays = response.data
                    if (this.myLastServiceDays.length)
                        this.myLastServiceDay = this.myLastServiceDays[0].id
                    this.lastServiceLoading = false
                    this.lastServiceDaysLoaded++
                    return response.data
                })
            if (this.myLastServiceDays.length) this.myLastServiceDay = this.myLastServiceDays[0].id
        },
        async getAmount() {
            if (!this.myCity || !this.myLastServiceDay) return []
            this.amountLoading = true
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            this.amount = await api
                .post(
                    route('api.report.step', {
                        report: 'announcements',
                        step: 'offerings',
                        city: this.myCity,
                        day: this.myLastServiceDay,
                    }),
                )
                .then((response) => {
                    this.amountLoading = false
                    this.amountLoaded++
                    return new Intl.NumberFormat('de-DE', {
                        style: 'currency',
                        currency: 'EUR',
                    }).format(response.data)
                })
            if (this.myLastServiceDays.length) this.myLastServiceDay = this.myLastServiceDays[0].id
        },
        /**
         * Übernimmt die ausgewählte Kirchengemeinde.
         *
         * @param {number} e Gemeinde-ID.
         * @returns {void}
         */
        setLocation(e) {
            this.myCity = e
        },
        submitForm() {
            submitReportForm(route('reports.render', { report: 'announcements' }), {
                city: this.myCity,
                service: this.myService,
                excludeRegularWeekly: this.excludeRegularWeekly,
                lastService: this.myLastServiceDay,
                offerings: this.amount,
            })
        },
    },
}
</script>

<style scoped></style>
