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
        :key="calendarState"
        :enable-control-sidebar="false"
        :title="pageTitle"
        no-padding
        no-content-header
        no-outer-padding
    >
        <template #navbar-left>
            <CalendarNavTop
                :date="new Date(myDate ?? 0)"
                :years="typedYears"
                :target-mode="targetMode"
                :target="target"
                :calendar-mode="calendarMode"
                :writable-cities="typedWritableCities"
                :can-create="canCreate"
                @toggle-target-mode="toggleTargetMode"
                @navigate="navigateTo"
            />
        </template>
        <template #navbar-right>
            <div class="calendar-topbar-actions">
                <div
                    class="btn-group calendar-mode-toggle"
                    role="group"
                    aria-label="Kalenderansicht umschalten"
                >
                    <input
                        id="calendarModeTopbarServices"
                        type="radio"
                        class="btn-check"
                        name="calendarModeTopbar"
                        autocomplete="off"
                        :checked="calendarMode === 'services'"
                        value="services"
                        @input="toggleCalendarMode('services')"
                    />
                    <label
                        class="btn btn-sm btn-outline-secondary calendar-topbar-button"
                        for="calendarModeTopbarServices"
                        title="Gottesdienstkalender anzeigen"
                    >
                        <span class="mdi mdi-church" />
                        <span class="d-none d-xl-inline">Gottesdienste</span>
                    </label>

                    <input
                        id="calendarModeTopbarEvents"
                        type="radio"
                        class="btn-check"
                        name="calendarModeTopbar"
                        autocomplete="off"
                        :checked="calendarMode === 'events'"
                        value="events"
                        @input="toggleCalendarMode('events')"
                    />
                    <label
                        class="btn btn-sm btn-outline-secondary calendar-topbar-button"
                        for="calendarModeTopbarEvents"
                        title="Veranstaltungskalender anzeigen"
                    >
                        <span class="mdi mdi-calendar" />
                        <span class="d-none d-xl-inline">Veranstaltungen</span>
                    </label>
                </div>

                <CalendarCitySelect
                    v-if="calendarMode == 'services'"
                    :cities="typedCities"
                />
                <CalendarSelect
                    v-if="calendarMode == 'events'"
                    :calendars="typedCalendars"
                    :model-value="selectedCalendar"
                    @update:model-value="selectCalendar"
                />
            </div>
        </template>
        <div
            v-if="calendarMode == 'services'"
            class="calendar-mode-container"
        >
            <div class="calendar-full-container">
                <CalendarPaneVertical
                    :key="calendarState"
                    :date="myDate"
                    :cities="cityList"
                    :initial-data="calendarData"
                    :target-mode="targetMode"
                    :target="target"
                    :can-create="canCreate"
                />
            </div>
        </div>
        <div
            v-if="calendarMode == 'events'"
            class="calendar-mode-container"
        >
            <div class="calendar-full-container">
                <EventsCalendar
                    :key="selectedCalendar.join(',') + myDate"
                    :date="myDate"
                    :calendar="selectedCalendar"
                    :writable-cities="typedWritableCities"
                />
            </div>
        </div>
        <Modal
            v-if="showTargetModeModal"
            :key="peopleLoaded"
            title="Person(en) schnell eintragen"
            close-button-label="Aktivieren"
            @close="setTarget"
            @cancel="cancelTargetMode"
        >
            <div
                v-if="!peopleLoaded"
                class="text-small text-muted"
            >
                <span class="mdi mdi-spin mdi-loading" />
                Personenliste wird geladen...
            </div>
            <div
                v-if="peopleLoaded"
                :key="myPeople.length"
            >
                <PeopleSelect
                    :key="myPeople.length"
                    v-model="target.people"
                    :people="myPeople"
                    :teams="myTeams"
                    label="Folgende Person(en) eintragen"
                />
            </div>
            <div
                v-if="!ministriesLoaded"
                class="text-small text-muted"
            >
                <span class="mdi mdi-spin mdi-loading" />
                Dienste werden geladen...
            </div>
            <div
                v-if="ministriesLoaded"
                :key="myMinistries.length"
            >
                <FormSelectize
                    :key="myMinistries.length"
                    v-model="target.ministry"
                    label="Für folgenden Dienst eintragen"
                    :options="myMinistries"
                />
            </div>
            <FormCheck
                v-model="target.exclusive"
                label="Bestehende Einträge überschreiben"
            />
        </Modal>
    </admin-layout>
</template>

<script>
import dayjs from 'dayjs'
import EventBus from '../../plugins/EventBus'
import { CalendarNewSortOrderEvent } from '../../events/CalendarNewSortOrderEvent'
import CalendarPaneVertical from '../../components/Calendar/Pane/Vertical.vue'
import Modal from '../../components/Ui/modals/Modal.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'
import CalendarNavTop from '../../components/Calendar/Nav/Top.vue'
import CalendarCitySelect from '../../components/Calendar/Nav/CitySelect.vue'
import CalendarSelect from '../../components/Calendar/Nav/CalendarSelect.vue'
import EventsCalendar from '../../components/Calendar/Pane/EventsCalendar.vue'
import { typedApi } from '../../components/LiturgyEditor/Types/ApiClient.js'

/** @typedef {import('../../components/Calendar/calendarTypes').CalendarPageProps} CalendarPageProps */
/** @typedef {import('../../components/Calendar/calendarTypes').CalendarId} CalendarId */
/** @typedef {import('../../components/Calendar/calendarTypes').CalendarCity} CalendarCity */
/** @typedef {import('../../components/Calendar/calendarTypes').CalendarPerson} CalendarPerson */
/** @typedef {import('../../components/Calendar/calendarTypes').CalendarOption} CalendarOption */
/** @typedef {import('../../components/Calendar/calendarTypes').CalendarTarget} CalendarTarget */

/**
 * Normalisiert die rohe Kalenderauswahl zu einer Liste von Kennungen.
 *
 * @param {unknown} value Rohe Kalenderauswahl aus den Nutzer-Einstellungen.
 * @returns {CalendarId[]} Liste der ausgewählten Kalenderkennungen.
 */
function normalizeCalendarSelection(value) {
    if (Array.isArray(value)) return /** @type {CalendarId[]} */ (value)
    if (value === null || value === undefined || value === '') return []
    return /** @type {CalendarId[]} */ ([value])
}

export default {
    components: {
        CalendarCitySelect,
        CalendarSelect,
        EventsCalendar,
        CalendarNavTop,
        FormCheck,
        FormSelectize,
        PeopleSelect,
        Modal,
        CalendarPaneVertical,
    },
    provide() {
        return {
            settings: this.$page.props.settings || {},
        }
    },
    props: {
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            required: true,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        years: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        canCreate: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
        ministries: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        writableCities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        calendars: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        initialCalendarData: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {CalendarPageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const calendarOptions = /** @type {CalendarOption[]} */ (this.calendars)
        const hasSavedCalendarSelection = Object.prototype.hasOwnProperty.call(
            pageProps.settings || {},
            'calendar_select',
        )
        const savedCalendarSelection = hasSavedCalendarSelection
            ? normalizeCalendarSelection(pageProps.settings['calendar_select'])
            : normalizeCalendarSelection(calendarOptions[0]?.id || null)

        return {
            calendarState: Math.random().toString(36).substr(2, 9),
            myDate: this.date,
            cityList: /** @type {CalendarCity[]} */ (this.cities),
            settings: /** @type {CalendarPageProps['settings']} */ (pageProps.settings || {}),
            calendarMode: /** @type {'services' | 'events'} */ (
                pageProps.settings['calendar_mode'] || 'services'
            ),
            targetMode: false,
            showTargetModeModal: false,
            peopleLoaded: 0,
            myPeople: /** @type {CalendarPerson[]} */ ([]),
            myTeams: /** @type {CalendarPerson[]} */ ([]),
            ministriesLoaded: false,
            myMinistries: /** @type {CalendarOption[]} */ ([]),
            target: /** @type {CalendarTarget} */ ({
                people: [],
                ministry: pageProps.currentUser.data.isPastor ? 'P' : null,
                exclusive: false,
            }),
            calendarData: this.initialCalendarData,
            selectedCalendar: savedCalendarSelection.filter((selectedId) =>
                calendarOptions.some((calendar) => String(calendar.id) === String(selectedId)),
            ),
        }
    },
    computed: {
        /**
         * Hebt die rohen Städte auf die von den Kalenderkomponenten erwartete Struktur.
         *
         * @returns {CalendarCity[]} Städte als Kalenderstädte.
         */
        typedCities() {
            return /** @type {CalendarCity[]} */ (this.cities)
        },
        /**
         * Hebt die rohen Jahreswerte auf die erwartete Zahlenliste.
         *
         * @returns {number[]} Jahre als Zahlen.
         */
        typedYears() {
            return /** @type {number[]} */ (this.years)
        },
        /**
         * Hebt die rohen schreibbaren Städte auf die erwartete Kalenderstruktur.
         *
         * @returns {CalendarCity[]} Schreibbare Städte als Kalenderstädte.
         */
        typedWritableCities() {
            return /** @type {CalendarCity[]} */ (this.writableCities)
        },
        /**
         * Hebt die rohen Kalender auf die erwartete Auswahlstruktur.
         *
         * @returns {CalendarOption[]} Kalender als Auswahloptionen.
         */
        typedCalendars() {
            return /** @type {CalendarOption[]} */ (this.calendars)
        },
        pageTitle() {
            return dayjs(this.myDate).format('MMMM YYYY')
        },
    },
    created() {
        if (undefined === this.settings['show_cc_details']) this.settings['show_cc_details'] = 0
        this.navigateTo(dayjs(this.myDate).format('YYYY-MM'))
    },
    mounted() {
        EventBus.listen(CalendarNewSortOrderEvent, this.sortHandler)
    },
    methods: {
        /**
         * Übernimmt eine neue Sortierung der Kalenderstädte.
         *
         * @param {import('../../events/CalendarNewSortOrderEvent').CalendarNewSortOrderEvent} e Sortierungsereignis.
         * @returns {void}
         */
        sortHandler(e) {
            this.cityList = e.list
        },
        /**
         * Öffnet oder schließt den Dialog für den schnellen Eintrag.
         *
         * @param {boolean} e Gewünschter Zustand des Zielmodus.
         * @returns {void}
         */
        toggleTargetMode(e) {
            if (!e) {
                this.targetMode = false
                return
            }
            this.showTargetModeModal = true
            this.ensureTargetModeDataLoaded()
        },
        /**
         * Wechselt zwischen Gottesdienst- und Veranstaltungskalender.
         *
         * @param {string} e Gewählter Kalendermodus.
         * @returns {void}
         */
        toggleCalendarMode(e) {
            this.calendarMode = /** @type {'services' | 'events'} */ (e || 'services')
            this.setUserSetting('calendar_mode', this.calendarMode)
        },
        setTarget() {
            this.showTargetModeModal = false
            this.targetMode = true
        },
        /**
         * Close the target-mode dialog without activating target mode.
         */
        cancelTargetMode() {
            this.showTargetModeModal = false
            this.targetMode = false
        },
        /**
         * Navigiert zu einem Datum im Format YYYY-MM.
         *
         * @param {string} targetDate Ziel-Datum.
         * @returns {void}
         */
        navigateTo(targetDate) {
            this.myDate = targetDate
        },
        /**
         * Normalisiert die Kalenderauswahl zu einer Liste von Kennungen.
         *
         * @param {unknown} value Rohe Kalenderauswahl.
         * @returns {CalendarId[]} Liste der ausgewählten Kalenderkennungen.
         */
        normalizeSelectedCalendar(value) {
            return normalizeCalendarSelection(value)
        },
        /**
         * Übernimmt die geänderte Kalenderauswahl und speichert sie.
         *
         * @param {unknown} e Neue Kalenderauswahl.
         * @returns {void}
         */
        selectCalendar(e) {
            this.selectedCalendar = this.normalizeSelectedCalendar(e)
            this.setUserSetting('calendar_select', this.selectedCalendar)
        },
        /**
         * Lädt Personen, Teams und Dienste für den schnellen Eintrag.
         *
         * @returns {void}
         */
        ensureTargetModeDataLoaded() {
            const pageProps = /** @type {CalendarPageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            if (!this.peopleLoaded) {
                typedApi(this.$api)()
                    .get(route('api.people.select'))
                    .then((response) => {
                        this.myPeople = response.data.users
                        this.myTeams = response.data.teams
                        this.target.people = this.myPeople.filter(
                            (person) => String(person.id) === String(pageProps.currentUser.data.id),
                        )
                        this.peopleLoaded = 1
                    })
            }

            if (!this.ministriesLoaded) {
                typedApi(this.$api)()
                    .get(route('api.ministries.list'))
                    .then((response) => {
                        this.myMinistries = [
                            { id: 'P', name: pageProps.labels['pastor'] ?? '' },
                            { id: 'O', name: pageProps.labels['organist'] ?? '' },
                            { id: 'M', name: pageProps.labels['sacristan'] ?? '' },
                        ]
                        for (const ministryKey in response.data) {
                            this.myMinistries.push({
                                id: response.data[ministryKey].category,
                                name: response.data[ministryKey].category,
                            })
                        }
                        this.ministriesLoaded = true
                    })
            }
        },
    },
}
</script>
<style scoped>
th,
td {
    vertical-align: top;
}

.calendar-full-container {
    display: flex;
    flex: 1 1 auto;
    min-height: 0;
    height: 100%;
    width: 100%;
    padding: 0;
    font-size: 0.875rem;
}

.calendar-mode-container {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-height: 0;
    height: 100%;
}

.calendar-topbar-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    flex-wrap: wrap;
}

.calendar-topbar-button {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    min-height: calc(2.25rem + 2px);
}

.calendar-mode-toggle .mdi {
    line-height: 1;
}

.calendar-mode-toggle .btn-check:checked + .btn {
    color: var(--bs-primary);
    background-color: var(--bs-primary-bg-subtle);
    border-color: var(--bs-primary-border-subtle);
}

@media (max-width: 991.98px) {
    .calendar-full-container {
        font-size: 0.8125rem;
    }

    .calendar-topbar-actions {
        gap: 0.25rem;
    }
}
</style>
