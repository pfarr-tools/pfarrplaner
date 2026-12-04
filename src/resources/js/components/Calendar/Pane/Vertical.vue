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
    <div class="calendar-month calendar-vertical">
        <div
            ref="calendarGridWrapper"
            class="calendar-grid-wrapper"
            :class="{ 'month-loading': loading }"
        >
            <table class="table table-bordered table-sm mb-0 calendar-grid">
                <colgroup>
                    <col class="day-column" />
                    <col
                        v-for="city in cities"
                        :key="'col_' + city.id"
                        class="city-column"
                    />
                </colgroup>
                <thead>
                    <tr>
                        <th class="no-print text-start city-title day-column-header" />
                        <th
                            v-for="city in cities"
                            :key="'header_' + city.id"
                            class="city-title"
                        >
                            <div class="city-title-content">
                                <span class="mdi mdi-map-marker-outline city-title-icon" />
                                <span class="city-title-text">{{ city.name }}</span>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="(day, dayDate) in monthDays"
                        :key="dayDate"
                    >
                        <CalendarDayHeader
                            :key="dayDate"
                            :day="day"
                        />
                        <CalendarCell
                            v-for="city in cities"
                            :key="'cell_' + city.id + '_' + dayDate"
                            :day="day"
                            :city="city"
                            :services="getServices(city, dayDate)"
                            :target-mode="targetMode"
                            :target="typedTarget"
                            :loading="loading"
                            @deleted="removeService"
                        />
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script>
import CalendarDayHeader from '../Day/Header.vue'
import CalendarCell from '../Cell.vue'
import { SERVICE_REALTIME_CHANGED_EVENT } from '../../../services/ServiceRealtime.js'
export default {
    name: 'CalendarPaneVertical',
    components: { CalendarCell, CalendarDayHeader },
    props: {
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            required: true,
        },
        cities: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarCity[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        canCreate: {
            type: Boolean,
            default: false,
        },
        collapseState: {
            type: Object,
            default: null,
        },
        targetMode: {
            type: Boolean,
            default: false,
        },
        target: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarTarget>} */
            type: Object,
            default: null,
        },
        initialData: {
            /** @type {import('vue').PropType<{
             *   data?: Record<string, import('../calendarTypes').CalendarDayData>,
             *   loadedDate?: string
             * }>} */
            type: Object,
            default: null,
        },
    },
    data() {
        const methods =
            /** @type {{ createMonthShell: (targetDate: string) => Record<string, import('../calendarTypes').CalendarDayData> }} */ (
                /** @type {unknown} */ (this)
            )
        /** @type {Record<string, import('../calendarTypes').CalendarDayData>} */
        const data =
            this.initialData?.data ||
            methods.createMonthShell(this.initialData?.loadedDate || this.date || '')
        return {
            loading: false,
            data,
            loadedDate: /** @type {string | null} */ (this.initialData?.loadedDate || null),
            /** @type {string | null} */
            loadingRequestDate: null,
        }
    },
    computed: {
        monthDays() {
            return this.data || this.createMonthShell(this.date || '')
        },
        /**
         * Stellt das Zuordnungsziel für die Kalenderzellen als allgemeines Objekt bereit.
         *
         * @returns {Record<string, unknown>} Ziel der schnellen Zuordnung.
         */
        typedTarget() {
            return /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (this.target))
        },
    },
    watch: {
        date(newVal) {
            if (this.loadedDate !== newVal) {
                this.loadServices()
            }
        },
    },
    mounted() {
        window.addEventListener(SERVICE_REALTIME_CHANGED_EVENT, this.serviceRealtimeHandler)
        if (this.loadedDate !== this.date) {
            this.loadServices()
        }
    },
    beforeUnmount() {
        window.removeEventListener(SERVICE_REALTIME_CHANGED_EVENT, this.serviceRealtimeHandler)
    },
    methods: {
        /**
         * Erzeugt ein leeres Monatsraster für ein Datum.
         *
         * @param {string} targetDate Datum im Format YYYY-MM.
         * @returns {Record<string, import('../calendarTypes').CalendarDayData>} Leeres Monatsraster.
         */
        createMonthShell(targetDate) {
            const monthStart = moment(targetDate + '-01')
            /** @type {Record<string, import('../calendarTypes').CalendarDayData>} */
            const result = {}
            const dayCount = monthStart.daysInMonth()

            for (let day = 1; day <= dayCount; day++) {
                const dayDate = monthStart.clone().date(day).format('YYYY-MM-DD')
                result[dayDate] = {
                    date: dayDate,
                    liturgy: {},
                    absences: [],
                    services: {},
                }
            }

            return result
        },
        /**
         * Stellt den cookie-authentifizierten HTTP-Client des API-Mixins bereit.
         *
         * @returns {import('axios').AxiosInstance} Authentifizierter HTTP-Client.
         */
        apiClient() {
            return /** @type {import('../calendarTypes').CalendarApiClient} */ (
                /** @type {unknown} */ (this.$api)
            )()
        },
        /**
         * Lädt den vollständigen Monatsdatensatz.
         *
         * @param {boolean} preserveScroll Scroll-Position nach dem Neuladen wiederherstellen.
         * @returns {void}
         */
        loadServices(preserveScroll = false) {
            if (this.loading && this.loadingRequestDate === this.date) return

            const requestDate = this.date || ''
            const scrollContainer = preserveScroll
                ? /** @type {HTMLElement | null} */ (
                      /** @type {unknown} */ (this.$refs['calendarGridWrapper'])
                  )
                : null
            const scrollTop = scrollContainer?.scrollTop || 0
            const scrollLeft = scrollContainer?.scrollLeft || 0
            this.loading = true
            this.loadingRequestDate = requestDate
            this.data = this.createMonthShell(requestDate)
            this.apiClient()
                .get(
                    route('api.calendar.month', {
                        date: requestDate,
                    }),
                )
                .then((response) => {
                    if (this.loadingRequestDate !== requestDate) return
                    this.data = response.data.data
                    this.loadedDate = response.data.loadedDate
                    this.loading = false
                    this.$forceUpdate()
                    if (scrollContainer) {
                        this.$nextTick(() => {
                            scrollContainer.scrollTop = scrollTop
                            scrollContainer.scrollLeft = scrollLeft
                        })
                    }
                })
                .catch(
                    /**
                     * Protokolliert einen fehlgeschlagenen Monatsabruf.
                     *
                     * @param {import('axios').AxiosError} error Aufgetretener Fehler.
                     */
                    (error) => {
                        if (this.loadingRequestDate !== requestDate) return
                        this.loading = false
                        console.error('[Pfarrplaner] Calendar month refresh failed', {
                            date: requestDate,
                            error,
                            status: error.response?.status,
                            url: error.config?.url,
                            responseData: error.response?.data,
                        })
                    },
                )
        },
        /**
         * Gibt die Gottesdienste einer Gemeinde an einem Tag zurück.
         *
         * @param {import('../calendarTypes').CalendarCity} city Gemeinde.
         * @param {string | number} day Datum im Format YYYY-MM-DD.
         * @returns {import('../calendarTypes').CalendarService[]} Gottesdienste des Tages.
         */
        getServices(city, day) {
            const dayKey = String(day)
            const services = this.data[dayKey]?.services
            if (!services) return []
            if (!city.is_org) return services[city.id] || []

            // org results: include all child ids
            // "unpack" the lists by ids to avoid duplicates
            /** @type {Record<import('../calendarTypes').CalendarId, import('../calendarTypes').CalendarService>} */
            const result = {}
            ;(services[city.id] || []).forEach((item) => {
                result[item.id] = item
            })
            ;(city.childIds || []).forEach((childId) => {
                ;(services[childId] || []).forEach((item) => {
                    result[item.id] = item
                })
            })
            return Object.values(result)
        },
        /**
         * Entfernt einen gelöschten Gottesdienst aus den lokalen Monatsdaten.
         *
         * @param {import('../calendarTypes').CalendarService} service Gelöschter Gottesdienst.
         * @returns {void}
         */
        removeService(service) {
            const serviceDate = service?.date
            const serviceId = service?.id
            const services = serviceDate ? this.data[serviceDate]?.services : undefined
            if (!serviceDate || !serviceId || !services) return

            Object.keys(services).forEach((cityId) => {
                services[cityId] = (services[cityId] || []).filter((item) => item.id !== serviceId)
            })
        },
        /**
         * Check whether a realtime change can affect the displayed month.
         *
         * @param {Event} event Browser-Ereignis mit der übertragenen Nutzlast.
         * @returns {boolean} Ob das aktuelle oder vorherige Datum sichtbar ist.
         */
        serviceEventAffectsDisplayedMonth(event) {
            const payload = /** @type {{ date?: unknown, oldDate?: unknown }} */ (
                /** @type {CustomEvent} */ (event).detail || {}
            )
            return [payload.date, payload.oldDate].some(
                (date) => typeof date === 'string' && date.slice(0, 7) === this.date,
            )
        },
        /**
         * Refresh the displayed month after a relevant realtime event.
         *
         * @param {Event} event Browser-Ereignis mit der übertragenen Nutzlast.
         * @returns {void}
         */
        serviceRealtimeHandler(event) {
            if (!this.serviceEventAffectsDisplayedMonth(event)) return

            this.loadServices(true)
        },
    },
}
</script>
<style scoped>
.calendar-vertical {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
}

.calendar-grid-wrapper {
    flex: 1 1 auto;
    min-height: 0;
    height: 100%;
    overflow: auto;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    background: #fff;
}

.calendar-grid {
    width: 100%;
    table-layout: fixed;
    margin-bottom: 0;
}

.day-column {
    width: 12rem;
}

.city-column {
    width: auto;
}

.city-title {
    position: sticky;
    top: 0;
    z-index: 20;
    padding: 0.55rem 0.65rem;
    background-color: #f8f9fa;
    border-bottom-width: 1px;
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}

.day-column-header {
    left: 0;
    z-index: 25;
}

.city-title-content {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.35rem;
    min-height: 2rem;
}

.city-title-icon {
    color: #6c757d;
    font-size: 1rem;
}

.city-title-text {
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.month-loading {
    min-height: 50vh;
}

:deep(th.day-header-cell) {
    position: sticky;
    left: 0;
    z-index: 15;
    background: #fff;
}

:deep(td.calendar-cell) {
    min-width: 0;
}

@media (max-width: 991.98px) {
    .day-column {
        width: 9.75rem;
    }

    .city-title {
        font-size: 0.72rem;
        padding: 0.45rem 0.35rem;
    }

    .city-title-content {
        flex-direction: column;
        gap: 0.15rem;
    }
}

@keyframes skeleton-shimmer {
    0% {
        background-position: 100% 50%;
    }
    100% {
        background-position: 0 50%;
    }
}
</style>
