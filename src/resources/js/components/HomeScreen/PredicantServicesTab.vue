<template>
    <div class="predicant-services-tab">
        <div
            class="predicant-services-tab__header d-flex justify-content-between align-items-center mb-3"
        >
            <h2>{{ title }}</h2>
            <FormSelectize
                v-model="selectedCities"
                label="Gemeinden"
                :options="cities"
                :multiple="true"
                class="predicant-services-tab__city-filter"
                @update:model-value="updateCities"
            />
        </div>

        <div
            v-if="filteredServices.length === 0"
            class="alert alert-info"
        >
            Es sind keine offenen Gottesdienste vorhanden.
        </div>

        <FakeTable
            v-else
            :columns="[3, 5, 2, 2]"
            :headers="['Gottesdienst', 'Details', 'Gemeinde', '']"
            collapsed-header="Offene Gottesdienste"
        >
            <div
                v-for="(service, serviceIndex) in filteredServices"
                :key="service.id"
                class="row mb-3 p-1"
                :class="{ 'stripe-odd': serviceIndex % 2 === 0 }"
            >
                <div class="col-md-3">
                    <BasicInfo :service="service" />
                </div>
                <div class="col-md-5">
                    <DetailsInfo :service="service" />
                </div>
                <div class="col-md-2">
                    {{ service.city?.name }}
                </div>
                <div class="col-md-2 text-end">
                    <button
                        class="btn btn-primary"
                        :disabled="claiming === service.id"
                        title="Gottesdienst übernehmen"
                        @click="claim(service)"
                    >
                        <span class="mdi mdi-account-check" /> Übernehmen
                    </button>
                </div>
            </div>
        </FakeTable>
    </div>
</template>

<script>
import BasicInfo from '../Service/BasicInfo.vue'
import DetailsInfo from '../Service/DetailsInfo.vue'
import FakeTable from '../Ui/FakeTable.vue'
import FormSelectize from '../Ui/forms/FormSelectize.vue'

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

export default {
    name: 'PredicantServicesTab',
    components: { BasicInfo, DetailsInfo, FakeTable, FormSelectize },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        description: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        user: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenUser>} */
            type: Object,
            required: true,
        },
        settings: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenSettings>} */
            type: Object,
            /**
             * Liefert als Standardwert eine leere Konfiguration.
             */
            default: () => ({}),
        },
        services: {
            /** @type {import('vue').PropType<import('./homeScreenTypes').HomeScreenService[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Gottesdienstliste.
             */
            default: () => [],
        },
        cities: {
            /** @type {import('vue').PropType<import('../Calendar/calendarTypes').CalendarCity[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Städteliste.
             */
            default: () => [],
        },
        config: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        return {
            /** @type {number[]} */
            selectedCities: (this.settings?.predicantServicesCities || []).map(Number),
            /** @type {import('./homeScreenTypes').HomeScreenId | null} */
            claiming: null,
            /** @type {import('./homeScreenTypes').HomeScreenService[]} */
            myServices: [...this.services],
        }
    },
    computed: {
        filteredServices() {
            if (!this.selectedCities.length) return this.myServices
            return this.myServices.filter(
                (service) =>
                    service.city_id !== undefined &&
                    this.selectedCities.includes(Number(service.city_id)),
            )
        },
    },
    watch: {
        /**
         * Übernimmt Änderungen der Gottesdienstliste des übergeordneten Reiters.
         *
         * @param {import('./homeScreenTypes').HomeScreenService[]} services Gottesdienste.
         * @returns {void}
         */
        services(services) {
            this.myServices = [...services]
        },
    },
    methods: {
        /**
         * Stellt den cookie-authentifizierten HTTP-Client des API-Mixins bereit.
         *
         * @returns {import('axios').AxiosInstance} Authentifizierter HTTP-Client.
         */
        apiClient() {
            return /** @type {import('../Calendar/calendarTypes').CalendarApiClient} */ (
                /** @type {unknown} */ (this.$api)
            )()
        },
        /**
         * Speichert die ausgewählten Gemeinden des Predigt-Dienstes.
         *
         * @param {import('./homeScreenTypes').HomeScreenId[]} cities Gewählte Gemeinden.
         * @returns {Promise<void>} Abschluss der Speicherung.
         */
        async updateCities(cities) {
            this.selectedCities = (cities || []).map(Number)
            await this.apiClient().post(
                route('setting.set', { user: this.user.id, key: 'predicantServicesCities' }),
                {
                    value: this.selectedCities,
                },
            )
        },
        /**
         * Übernimmt einen Gottesdienst als Prediger.
         *
         * @param {import('./homeScreenTypes').HomeScreenService} service Gottesdienst.
         * @returns {Promise<void>} Abschluss der Übernahme.
         */
        async claim(service) {
            this.claiming = service.id
            try {
                await this.apiClient().post(
                    route('api.service.claimPredicant', { service: service.id }),
                )
                const index = this.myServices.findIndex((item) => item.id === service.id)
                if (index !== -1) this.myServices.splice(index, 1)
            } finally {
                this.claiming = null
            }
        },
    },
}
</script>

<style scoped>
.predicant-services-tab__header {
    flex-wrap: wrap;
    gap: 0.75rem;
}

.predicant-services-tab__city-filter {
    flex: 0 1 24rem;
    max-width: 100%;
}
</style>
