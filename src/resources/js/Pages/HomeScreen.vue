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
        :title="'Willkommen, ' + (user['first_name'] ? user['first_name'] : user['name']) + '!'"
    >
        <template #navbar-left>
            <div class="btn-group me-1">
                <inertia-link
                    class="btn btn-primary"
                    :href="route('calendar')"
                >
                    <span class="mdi mdi-calendar" />
                    <span class="d-none d-md-inline">Zum Kalender</span>
                </inertia-link>
                <button
                    type="button"
                    class="btn btn-primary dropdown-toggle dropdown-toggle-split"
                    data-bs-toggle="dropdown"
                    aria-haspopup="true"
                    aria-expanded="false"
                >
                    <span class="visually-hidden">Weitere Optionen aufklappen</span>
                </button>
                <div class="dropdown-menu p-1">
                    <date-picker
                        v-model="myQuickPickerDate"
                        inline
                        auto-apply
                        :time-config="{ enableTimePicker: false }"
                        @update:model-value="quickPickerUpdated"
                    />
                    <hr />
                    <div class="px-2 mb-2 text-sm">
                        <NavButton
                            :key="myQuickPickViewDate.toISOString()"
                            type="secondary btn-sm"
                            icon="mdi mdi-calendar"
                            force-icon
                            :title="quickPickerMonthText + ' im Kalender öffnen'"
                            @click="openCalendar"
                        >
                            {{ quickPickerMonthText }} öffnen
                        </NavButton>
                    </div>
                    <div
                        v-if="myQuickPickerLoading"
                        class="text-center text-muted"
                        style="font-size: 4em"
                    >
                        <span class="mdi mdi-spin mdi-loading" />
                    </div>
                    <div
                        v-if="!myQuickPickerLoading && myQuickPickerServices.length > 0"
                        :key="myQuickPickerChanges"
                        class="px-2"
                    >
                        <div
                            v-for="service in myQuickPickerServices"
                            :key="service.id"
                            class="mb-2"
                            style="font-size: 0.8em"
                        >
                            <div class="text-bold">
                                {{ service.timeText }} {{ service.titleText }}
                            </div>
                            <div class="text-sm text-muted">
                                {{ service.locationText }}
                            </div>
                            <div class="text-end">
                                <NavButton
                                    type="primary btn-sm"
                                    icon="mdi mdi-pencil"
                                    force-icon
                                    title="Gottesdienst bearbeiten"
                                    @click="editService(service)"
                                />
                                <NavButton
                                    type="light  btn-sm"
                                    icon="mdi mdi-view-list"
                                    force-icon
                                    title="Liturgie bearbeiten"
                                    @click="editLiturgy(service)"
                                />
                                <NavButton
                                    type="light btn-sm"
                                    icon="mdi mdi-microphone"
                                    force-icon
                                    title="Predigt bearbeiten"
                                    @click="editSermon(service)"
                                />
                            </div>
                        </div>
                    </div>
                    <div
                        v-if="!myQuickPickerLoading && myQuickPickerServices.length == 0"
                        :key="myQuickPickerChanges"
                        class="text-sm text-muted px-2 mb-2"
                    >
                        An diesem Tag sind noch keine Gottesdienste geplant.
                    </div>
                </div>
            </div>

            <CreateServiceWizardButton
                type="success"
                :cities="cities"
            />

            <inertia-link
                v-if="config.wizardButtons == '1'"
                class="btn btn-light"
                :href="route('baptisms.create')"
            >
                <span class="mdi mdi-water" />
                <span class="d-none d-md-inline">Taufe anlegen...</span> </inertia-link
            >&nbsp;
            <inertia-link
                v-if="config.wizardButtons == '1'"
                class="btn btn-light"
                :href="route('funerals.wizard')"
            >
                <span class="mdi mdi-grave-stone" />
                <span class="d-none d-md-inline">Beerdigung anlegen...</span> </inertia-link
            >&nbsp;
            <a
                v-if="config.wizardButtons == '1'"
                class="btn btn-light"
                :href="route('weddings.wizard')"
                ><span class="mdi mdi-ring" />
                <span class="d-none d-md-inline">Trauung anlegen...</span></a
            >&nbsp;
        </template>
        <template #navbar-right>
            <button
                class="btn btn-outline-secondary"
                title="Anzeigeeinstellung"
                @click="$inertia.get(route('user.profile'))"
            >
                <span class="mdi mdi-cog" /> <span class="d-none d-md-inline">Anzeige</span>
            </button>
        </template>

        <template #before-flash>
            <div
                v-if="
                    mySettings['homeScreenConfig'].showReplacements && typedReplacements.length > 0
                "
                class="alert alert-info"
            >
                <div class="text-bold">Du vertrittst aktuell:</div>
                <ul>
                    <li
                        v-for="replacement in typedReplacements"
                        :key="replacement.id"
                    >
                        {{ replacement.absence.user.name }} ({{ replacement.absence.reason }},
                        {{ moment(replacement.from).format('DD.MM.YYYY') }} -
                        {{ moment(replacement.to).format('DD.MM.YYYY') }})
                        <div
                            v-if="replacement.absence.replacement_notes"
                            class="replacement-note"
                        >
                            <small
                                ><span class="fw-bold">Hinweis: </span
                                ><span>{{ replacement.absence.replacement_notes }}</span></small
                            >
                        </div>
                    </li>
                </ul>
            </div>
            <div
                v-if="
                    mySettings['homeScreenConfig'].showReplacements &&
                    typedMasteredPools &&
                    typedMasteredPools.length > 0
                "
                class="alert alert-info"
            >
                <div class="text-bold">Du bist aktuell Poolmaster:in für folgende Pools:</div>
                <ul>
                    <li
                        v-for="masteredPool in typedMasteredPools"
                        :key="masteredPool.pool.id"
                    >
                        <b>{{ masteredPool.pool.name }}</b> ({{
                            moment(masteredPool.start).format('DD.MM.YYYY')
                        }}
                        - {{ moment(masteredPool.end).format('DD.MM.YYYY') }})<br />
                        <template
                            v-if="
                                masteredPool.current_replacements &&
                                masteredPool.current_replacements.length > 0
                            "
                        >
                            Dort vertrittst du aktuell:
                            <ul>
                                <li
                                    v-for="replacement in masteredPool.current_replacements"
                                    :key="replacement.id"
                                >
                                    {{ replacement.absence.user.name }} ({{
                                        replacement.absence.reason
                                    }}, {{ moment(replacement.from).format('DD.MM.YYYY') }} -
                                    {{ moment(replacement.to).format('DD.MM.YYYY') }})
                                    <div
                                        v-if="replacement.absence.replacement_notes"
                                        class="replacement-note"
                                    >
                                        <small
                                            ><span class="fw-bold">Hinweis: </span
                                            ><span>{{
                                                replacement.absence.replacement_notes
                                            }}</span></small
                                        >
                                    </div>
                                </li>
                            </ul>
                        </template>
                        <template v-else> Dort musst du aktuell niemanden vertreten. </template>
                    </li>
                </ul>
            </div>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <li
                    v-for="screenTab in myTabs"
                    :id="screenTab.key + 'Tab'"
                    :key="screenTab.key"
                    class="nav-item"
                    @click.prevent.stop="loadTab(screenTab)"
                >
                    <a
                        class="nav-link"
                        :class="{ active: myActiveTab == screenTab.key }"
                        href="#"
                        role="tab"
                        data-bs-toggle="tab"
                        @click.prevent.stop="loadTab(screenTab)"
                    >
                        {{ screenTab.title }}
                        <span
                            v-if="screenTab.count > 0"
                            :key="'__' + (screenTab.count || '')"
                            class="badge"
                            :class="
                                screenTab.badgeType ? 'bg-' + screenTab.badgeType : 'bg-primary'
                            "
                            >{{ screenTab.count }}</span
                        >
                    </a>
                </li>
            </TabHeaders>
        </template>
        <div
            v-if="myTabsConfig.tabs.length == 0"
            class="alert alert-info"
        >
            Dieser Startbildschirm ist noch ziemlich leer. In deinem Profil kannst du einstellen,
            was du hier sehen möchtest.
            <div>
                <a
                    class="btn btn-primary"
                    :href="route('user.profile', { tab: 'homeScreenConfiguration' })"
                    >Profil bearbeiten</a
                >
            </div>
        </div>
        <Tabs>
            <Tab
                v-for="screenTab in myTabs"
                :id="screenTab.key"
                :key="screenTab.key"
                :active-tab="myActiveTab"
            >
                <component
                    :is="tabComponent(screenTab)"
                    v-if="screenTab.loaded"
                    v-bind="screenTab"
                    :user="user"
                    :settings="mySettings"
                    :config="mySettings['homeScreenTabsConfig']['tabs'][screenTab.index]?.config"
                />
                <div
                    v-else
                    class="tab-loader"
                >
                    <span class="mdi mdi-spin mdi-loading" />
                </div>
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import TabHeaders from '../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../components/Ui/tabs/tabHeader.vue'
import Tabs from '../components/Ui/tabs/tabs.vue'
import Tab from '../components/Ui/tabs/tab.vue'
import AdminTab from '../components/HomeScreen/AdminTab.vue'
import AdminBackupTab from '../components/HomeScreen/AdminBackupTab.vue'
import AbsencesTab from '../components/HomeScreen/AbsencesTab.vue'
import AbsenceRequestsTab from '../components/HomeScreen/AbsenceRequestsTab.vue'
import BaptismsTab from '../components/HomeScreen/BaptismsTab.vue'
import CasesTab from '../components/HomeScreen/CasesTab.vue'
import FuneralsTab from '../components/HomeScreen/FuneralsTab.vue'
import MissingEntriesTab from '../components/HomeScreen/MissingEntriesTab.vue'
import NextOfferingsTab from '../components/HomeScreen/NextOfferingsTab.vue'
import NextServicesTab from '../components/HomeScreen/NextServicesTab.vue'
import PredicantServicesTab from '../components/HomeScreen/PredicantServicesTab.vue'
import RegistrationsTab from '../components/HomeScreen/RegistrationsTab.vue'
import StreamingTab from '../components/HomeScreen/StreamingTab.vue'
import WeddingsTab from '../components/HomeScreen/WeddingsTab.vue'
import FormDatePicker from '../components/Ui/forms/FormDatePicker.vue'
import NavButton from '../components/Ui/buttons/NavButton.vue'
import CreateServiceWizardButton from '../components/Ui/wizards/CreateServiceWizardButton.vue'
import { SERVICE_REALTIME_CHANGED_EVENT } from '../services/ServiceRealtime.js'
import { resolveApiClient } from '../components/Ui/apiClient.js'
import dayjs from 'dayjs'

/**
 * Konfiguration eines einzelnen Startbildschirm-Tabs.
 *
 * @typedef {{ type: string, config?: Record<string, unknown>, [key: string]: unknown }} HomeScreenTabDefinition
 */

/**
 * Vollständige Tab-Konfiguration des Startbildschirms.
 *
 * @typedef {{ tabs: HomeScreenTabDefinition[], [key: string]: unknown }} HomeScreenTabsConfig
 */

/**
 * Allgemeine Anzeigeeinstellungen des Startbildschirms.
 *
 * @typedef {{ wizardButtons: boolean|string|number, showReplacements: boolean, [key: string]: unknown }} HomeScreenConfig
 */

/**
 * Laufzeitzustand eines angezeigten Tabs.
 *
 * @typedef {Object} HomeTabView
 * @property {string} key Eindeutiger Schlüssel des Tabs.
 * @property {string} type Typ des Tabs.
 * @property {string} title Angezeigter Titel.
 * @property {number} index Index in der Tab-Konfiguration.
 * @property {string} description Beschreibung des Tabs.
 * @property {number} count Anzahl der Einträge.
 * @property {boolean} loaded Ob die Tab-Daten bereits geladen wurden.
 * @property {HomeScreenTabDefinition} [tabObject] Ursprüngliche Tab-Konfiguration.
 * @property {string} [badgeType] Farbe des Zähler-Badges.
 * @property {unknown} [extra] Weitere, von Tab-Komponenten genutzte Werte.
 */

/**
 * Gottesdienst aus der Schnellauswahl des Startbildschirms.
 *
 * @typedef {{ id: number|string, slug?: string, timeText?: string, titleText?: string, locationText?: string, [key: string]: unknown }} QuickPickService
 */

/**
 * Vertretung mit den Angaben zur zugehörigen Abwesenheit.
 *
 * @typedef {{ id: number|string, from: string, to: string, absence: { user: { name: string }, reason: string, replacement_notes?: string | null }, [key: string]: unknown }} HomeReplacement
 */

/**
 * Poolmaster-Einsatz mit den aktuell zu vertretenden Abwesenheiten.
 *
 * @typedef {{ id: number|string, start: string, end: string, pool: { id: number|string, name: string }, current_replacements?: HomeReplacement[], [key: string]: unknown }} MasteredPool
 */

/**
 * Stellt sicher, dass die Tab-Konfiguration immer ein Array enthält.
 *
 * @param {unknown} config Rohwert aus den Inertia-Props.
 * @returns {HomeScreenTabsConfig} Normalisierte Tab-Konfiguration.
 */
function normalizeHomeScreenTabsConfig(config) {
    if (!config || typeof config !== 'object' || Array.isArray(config)) {
        return { tabs: [] }
    }

    const source = /** @type {Record<string, unknown>} */ (config)
    const tabs = Array.isArray(source['tabs'])
        ? source['tabs'].filter(
              (tab) =>
                  Boolean(tab) &&
                  typeof tab === 'object' &&
                  typeof (/** @type {{ type?: unknown }} */ (tab).type) === 'string',
          )
        : []

    return {
        ...source,
        tabs: /** @type {HomeScreenTabDefinition[]} */ (tabs),
    }
}

/**
 * Stellt sicher, dass die Anzeigeeinstellungen vollständig sind.
 *
 * @param {unknown} config Rohwert aus den Inertia-Props.
 * @returns {HomeScreenConfig} Normalisierte Anzeigeeinstellungen.
 */
function normalizeHomeScreenConfig(config) {
    if (!config || typeof config !== 'object' || Array.isArray(config)) {
        return {
            wizardButtons: false,
            showReplacements: false,
        }
    }

    const source = /** @type {Record<string, unknown>} */ (config)
    const wizardButtons =
        typeof source['wizardButtons'] === 'string' ||
        typeof source['wizardButtons'] === 'boolean' ||
        typeof source['wizardButtons'] === 'number'
            ? source['wizardButtons']
            : false
    const showReplacements =
        typeof source['showReplacements'] === 'boolean' ? source['showReplacements'] : false

    return {
        ...source,
        wizardButtons,
        showReplacements,
    }
}

export default {
    name: 'HomeScreen',
    components: {
        CreateServiceWizardButton,
        NavButton,
        FormDatePicker,
        TabHeader,
        TabHeaders,
        Tabs,
        Tab,
        AdminTab,
        AdminBackupTab,
        AbsencesTab,
        AbsenceRequestsTab,
        BaptismsTab,
        CasesTab,
        FuneralsTab,
        MissingEntriesTab,
        NextOfferingsTab,
        NextServicesTab,
        PredicantServicesTab,
        RegistrationsTab,
        StreamingTab,
        WeddingsTab,
    },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        settings: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        activeTab: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        replacements: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        tab: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        tabTitles: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        masteredPools: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    /**
     * Initialer Zustand des Startbildschirms.
     *
     * @returns {{
     *   myUser: unknown,
     *   mySettings: {
     *     homeScreenConfig: HomeScreenConfig,
     *     homeScreenTabsConfig: HomeScreenTabsConfig,
     *     [key: string]: unknown
     *   },
     *   config: HomeScreenConfig,
     *   myTabNames: string[],
     *   myTabsConfig: HomeScreenTabsConfig,
     *   myTabs: Record<string, HomeTabView>,
     *   myActiveTab: string | null,
     *   myDatePickerSettings: { format: string, locale: string },
     *   myQuickPickerDate: import('dayjs').Dayjs,
     *   myQuickPickViewDate: import('dayjs').Dayjs,
     *   myQuickPickerServices: QuickPickService[],
     *   myQuickPickerChanges: number,
     *   myQuickPickerLoading: boolean
     * }}
     */
    data() {
        const myTabNames = this.settings['homeScreenTabs']
            ? String(this.settings['homeScreenTabs']).split(',')
            : []
        const homeScreenConfig = normalizeHomeScreenConfig(this.settings['homeScreenConfig'])
        const tabsConfig = normalizeHomeScreenTabsConfig(this.settings['homeScreenTabsConfig'])

        return {
            myUser: this.user,
            mySettings: {
                ...this.settings,
                homeScreenConfig,
                homeScreenTabsConfig: tabsConfig,
            },
            config: homeScreenConfig,
            myTabNames: myTabNames,
            myTabsConfig: tabsConfig,
            myTabs: {},
            myActiveTab:
                this.activeTab || (tabsConfig.tabs[0] ? tabsConfig.tabs[0].type + '0' : null),
            myDatePickerSettings: {
                format: 'L',
                locale: 'de',
            },
            myQuickPickerDate: moment(),
            myQuickPickViewDate: moment(),
            myQuickPickerServices: [],
            myQuickPickerChanges: 0,
            myQuickPickerLoading: true,
        }
    },
    computed: {
        /**
         * Monat des aktuell gewählten Schnellauswahl-Datums.
         *
         * @returns {string} Lokalisierter Monat mit Jahr.
         */
        quickPickerMonthText() {
            return this.myQuickPickViewDate.locale('de').format('MMMM YYYY')
        },
        /**
         * Liefert die Vertretungen mit konkretem Elementtyp für die Anzeige.
         *
         * @returns {HomeReplacement[]} Vertretungen aus den Inertia-Props.
         */
        typedReplacements() {
            return /** @type {HomeReplacement[]} */ (
                this.replacements.filter(
                    (replacement) =>
                        Boolean(replacement) &&
                        typeof replacement === 'object' &&
                        !Array.isArray(replacement),
                )
            )
        },
        /**
         * Liefert die Poolmaster-Einsätze mit konkretem Elementtyp für die Anzeige.
         *
         * @returns {MasteredPool[]} Poolmaster-Einsätze aus den Inertia-Props.
         */
        typedMasteredPools() {
            return /** @type {MasteredPool[]} */ (
                this.masteredPools.filter(
                    (masteredPool) =>
                        Boolean(masteredPool) &&
                        typeof masteredPool === 'object' &&
                        !Array.isArray(masteredPool),
                )
            )
        },
    },
    created() {
        this.myTabsConfig.tabs.forEach((tab, tabIndex) => {
            this.myTabs[tab.type + tabIndex] = {
                title:
                    typeof this.tabTitles[tabIndex] === 'string'
                        ? this.tabTitles[tabIndex]
                        : tab.type,
                key: tab.type + tabIndex,
                type: tab.type,
                index: tabIndex,
                description: '',
                count: 0,
                tabObject: tab,
                loaded: false,
            }
        })
    },
    async mounted() {
        window.addEventListener(SERVICE_REALTIME_CHANGED_EVENT, this.serviceRealtimeHandler)

        const activeTab = this.myActiveTab
        if (activeTab) {
            await resolveApiClient(this.$api)
                .get(
                    route('api.tab', {
                        tab: activeTab,
                    }),
                )
                .then((response) => {
                    const data = /** @type {{ data: Partial<HomeTabView> }} */ (response.data)
                    const tab = this.myTabs[activeTab]
                    if (!tab) return

                    this.myTabs[activeTab] = { ...tab, ...data.data, loaded: true }
                    this.$forceUpdate()
                })

            Object.keys(this.myTabs).forEach((tabKey) => {
                resolveApiClient(this.$api)
                    .get(
                        route('api.tab.count', {
                            tab: tabKey,
                        }),
                    )
                    .then((response) => {
                        const data = /** @type {{ key: string, count: number }} */ (response.data)
                        const tab = this.myTabs[data.key]
                        if (!tab) return

                        tab.count = data.count
                        this.$forceUpdate()
                    })
            })

            Object.keys(this.myTabs).forEach((tabKey) => {
                const tab = this.myTabs[tabKey]
                if (tab?.loaded) return

                resolveApiClient(this.$api)
                    .get(
                        route('api.tab', {
                            tab: tabKey,
                        }),
                    )
                    .then((response) => {
                        const data = /** @type {{ data: Partial<HomeTabView> }} */ (response.data)
                        const currentTab = this.myTabs[tabKey]
                        if (!currentTab) return

                        this.myTabs[tabKey] = {
                            ...currentTab,
                            ...data.data,
                            loaded: true,
                        }
                        this.$forceUpdate()
                    })
            })
        }

        this.quickPickDate(this.myQuickPickerDate)
    },
    beforeUnmount() {
        window.removeEventListener(SERVICE_REALTIME_CHANGED_EVENT, this.serviceRealtimeHandler)
    },
    methods: {
        serviceRealtimeHandler() {
            Object.keys(this.myTabs)
                .filter((tabKey) => this.myTabs[tabKey]?.loaded)
                .forEach((tabKey) => {
                    resolveApiClient(this.$api)
                        .get(route('api.tab', { tab: tabKey }))
                        .then((response) => {
                            const data = /** @type {{ data: Partial<HomeTabView> }} */ (
                                response.data
                            )
                            const tab = this.myTabs[tabKey]
                            if (!tab) return

                            this.myTabs[tabKey] = { ...tab, ...data.data, loaded: true }
                            this.$forceUpdate()
                        })
                        .catch((error) => this.logTabRefreshError(tabKey, error))
                })

            this.quickPickDate(this.myQuickPickerDate)
        },
        /**
         * Protokolliert einen fehlgeschlagenen Realtime-Refresh eines Tabs.
         *
         * @param {string} tabKey Schlüssel des betroffenen Tabs.
         * @param {unknown} error Aufgetretener Fehler.
         * @returns {void}
         */
        logTabRefreshError(tabKey, error) {
            console.error('[Pfarrplaner] Home screen realtime refresh failed', {
                tab: tabKey,
                error,
            })
        },
        /**
         * Aktualisiert die Schnellauswahl und das sichtbare Kalenderdatum.
         *
         * @param {unknown} value Neuer Wert des Datums-Pickers.
         * @returns {void}
         */
        quickPickerUpdated(value) {
            this.quickPickDate(value)
            this.updateViewDate()
        },
        /**
         * Bestimmt den Komponentennamen zum Tab-Typ.
         *
         * @param {HomeTabView} tab Anzuzeigender Tab.
         * @returns {string} Registrierter Komponentenname.
         */
        tabComponent(tab) {
            return tab.type.charAt(0).toUpperCase() + tab.type.slice(1) + 'Tab'
        },
        /**
         * Aktiviert einen Tab.
         *
         * @param {HomeTabView} tab Anzuzeigender Tab.
         * @returns {void}
         */
        loadTab(tab) {
            this.myActiveTab = tab.key
            this.$forceUpdate()
        },
        /**
         * Lädt die Gottesdienste für das gewählte Schnellauswahl-Datum.
         *
         * @param {unknown} d Neuer Datumswert des Pickers.
         * @returns {void}
         */
        quickPickDate(d) {
            const input =
                typeof d === 'string' ||
                typeof d === 'number' ||
                d instanceof Date ||
                dayjs.isDayjs(d)
                    ? d
                    : undefined
            const quickPickerDate = moment(input)
            if (!quickPickerDate.isValid()) {
                return
            }

            this.myQuickPickerDate = quickPickerDate
            this.myQuickPickerLoading = true
            resolveApiClient(this.$api)
                .get(
                    route('api.calendar.quick-pick', {
                        date: this.myQuickPickerDate.format('DD.MM.YYYY'),
                    }),
                )
                .then((response) => {
                    this.myQuickPickerServices = /** @type {QuickPickService[]} */ (response.data)
                    this.myQuickPickerLoading = false
                    this.myQuickPickerChanges++
                    this.$forceUpdate()
                })
        },
        /**
         * Übernimmt das sichtbare Datum aus einem Date-Picker-Event.
         *
         * @param {{ viewDate?: import('dayjs').Dayjs } | undefined} [e] Date-Picker-Event.
         * @returns {void}
         */
        updateViewDate(e) {
            if (e?.viewDate) {
                this.myQuickPickViewDate = e.viewDate
            }
            this.$forceUpdate()
        },
        openCalendar() {
            this.$inertia.get(
                route('calendar', { date: this.myQuickPickViewDate.format('YYYY-MM') }),
            )
        },
        /**
         * Öffnet den Editor für einen Gottesdienst.
         *
         * @param {QuickPickService} service Ausgewählter Gottesdienst.
         * @returns {void}
         */
        editService(service) {
            this.$inertia.get(route('service.edit', { service: service.slug }))
        },
        /**
         * Öffnet den Liturgie-Editor für einen Gottesdienst.
         *
         * @param {QuickPickService} service Ausgewählter Gottesdienst.
         * @returns {void}
         */
        editLiturgy(service) {
            this.$inertia.get(route('liturgy.editor', { service: service.slug }))
        },
        /**
         * Öffnet den Predigt-Editor für einen Gottesdienst.
         *
         * @param {QuickPickService} service Ausgewählter Gottesdienst.
         * @returns {void}
         */
        editSermon(service) {
            this.$inertia.get(route('service.sermon.editor', { service: service.slug }))
        },
    },
}
</script>

<style scoped>
.card-header {
    padding-bottom: 0 !important;
    background-color: #fcfcfc;
}

ul.nav.nav-tabs {
    margin-bottom: 0;
    border-bottom-width: 0;
}

.tab-setup a {
    font-size: 0.7em;
    color: #c3c3c3 !important;
}

.tab-setup a:hover {
    color: darkgray !important;
    text-decoration: none;
}

.alert a {
    text-decoration: none;
}

.replacement-note {
    white-space: pre-line;
}

.tab-loader {
    width: 100%;
    margin-top: 30vh;
    font-size: 8em;
    text-align: center;
    color: lightgray;
}

:deep(.dp__menu) {
    border: none !important;
}
</style>
