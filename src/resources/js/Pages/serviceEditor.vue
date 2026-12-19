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
    <div class="service-editor">
        <admin-layout title="Veranstaltung bearbeiten">
            <template #navbar-left>
                <div class="btn-group me-1">
                    <button
                        type="button"
                        class="btn btn-primary"
                        title="Speichern und schließen"
                        @click.prevent="saveService(true)"
                    >
                        <span class="mdi mdi-content-save d-md-none" /><span
                            class="d-none d-md-inline"
                        >
                            Speichern</span
                        >
                    </button>
                    <button
                        type="button"
                        class="btn btn-primary dropdown-toggle dropdown-toggle-split"
                        data-bs-toggle="dropdown"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        <span class="visually-hidden">Weitere Optionen aufklappen</span>
                    </button>
                    <div class="dropdown-menu">
                        <button
                            type="button"
                            class="dropdown-item"
                            @click.prevent="saveService(false)"
                        >
                            <span class="mdi mdi-content-save" /> Speichern, ohne zu schließen
                        </button>
                        <button
                            type="button"
                            class="dropdown-item"
                            @click.prevent="cancelEdit"
                        >
                            <span class="mdi mdi-cancel" /> Schließen, ohne zu speichern
                        </button>
                    </div>
                </div>
                <button
                    class="btn btn-danger"
                    @click.prevent="deleteService"
                >
                    <span class="mdi mdi-delete d-md-none" /><span class="d-none d-md-inline">
                        Löschen</span
                    ></button
                >&nbsp;
            </template>
            <template #navbar-right>
                <div
                    v-if="editedService.event_class == 'service'"
                    class="btn-group calendar-mode-toggle"
                    role="group"
                    aria-label="Ansicht umschalten"
                >
                    <InertiaLink
                        class="btn btn-secondary"
                        :href="route('service.edit', [editedService.slug])"
                    >
                        <span class="mdi mdi-pencil me-1" />
                        <span class="d-none d-xl-inline">Bearbeiten</span>
                    </InertiaLink>
                    <InertiaLink
                        class="btn btn-outline-secondary"
                        :href="route('liturgy.editor', [editedService.slug])"
                        title="Liturgie anzeigen"
                    >
                        <span class="mdi mdi-view-list me-1" />
                        <span class="d-none d-xl-inline">Liturgie</span>
                    </InertiaLink>
                    <InertiaLink
                        class="btn btn-outline-secondary"
                        :href="route('service.sermon.editor', [editedService.slug])"
                        title="Liturgie anzeigen"
                    >
                        <span class="mdi mdi-microphone me-1" />
                        <span class="d-none d-xl-inline">Predigt</span>
                    </InertiaLink>
                </div>
                <InertiaLink
                    class="btn btn-outline-secondary"
                    :href="route('service.ads', [editedService.slug])"
                    title="Werbung bearbeiten"
                >
                    <span class="mdi mdi-bullhorn me-1" />
                    <span class="d-none d-xl-inline">Werbung</span>
                </InertiaLink>

                <div class="ms-1 dropdown show">
                    <button
                        id="dropdownMenuLink"
                        class="btn btn-outline-secondary dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        Weitere Aktionen
                    </button>

                    <div
                        v-if="editedService.slug"
                        class="dropdown-menu"
                        aria-labelledby="dropdownMenuLink"
                    >
                        <a
                            class="dropdown-item"
                            :href="route('service.ical', { service: editedService.slug })"
                            >In Outlook übernehmen</a
                        >
                        <!--
                        This report is currently not needed and therefore disabled
                        <a class="dropdown-item"
                           :href="route('reports.setup', {report: 'regulatory', service: service.id})">Meldung an das
                            Ordnungsamt</a>
                            -->
                    </div>
                </div>
            </template>
            <template #tab-headers>
                <TabHeaders>
                    <TabHeader
                        id="home"
                        title="Allgemeines"
                        :active-tab="activeTab"
                    />
                    <TabHeader
                        v-if="editedService.event_class == 'service'"
                        id="people"
                        title="Mitwirkende"
                        :active-tab="activeTab"
                        :count="peopleCount"
                    />
                    <TabHeader
                        v-if="editedService.event_class == 'event'"
                        id="recurrence"
                        title="Wiederholungen"
                        :active-tab="activeTab"
                    />
                    <TabHeader
                        v-if="editedService.event_class == 'service'"
                        id="offerings"
                        title="Opfer"
                        :active-tab="activeTab"
                    />
                    <TabHeader
                        v-if="editedService.event_class == 'service' && editedService.id"
                        id="rites"
                        title="Kasualien"
                        :active-tab="activeTab"
                        :count="
                            (editedService.funerals?.length ?? 0) +
                            (editedService.baptisms?.length ?? 0) +
                            (editedService.weddings?.length ?? 0)
                        "
                    />
                    <TabHeader
                        v-if="editedService.event_class == 'service'"
                        id="cc"
                        title="Kinderkirche"
                        :active-tab="activeTab"
                    />
                    <TabHeader
                        v-if="
                            editedService.event_class == 'service' &&
                            editedService.id &&
                            hasStreaming
                        "
                        id="streaming"
                        title="Streaming"
                        :active-tab="activeTab"
                    />
                    <TabHeader
                        id="registrations"
                        title="Anmeldungen"
                        :active-tab="activeTab"
                        :count="editedService.seating?.count ?? 0"
                    />
                    <TabHeader
                        v-if="editedService.id"
                        id="attachments"
                        title="Dateien"
                        :active-tab="activeTab"
                        :count="countAttachments()"
                    />
                    <TabHeader
                        v-if="editedService.id"
                        id="comments"
                        title="Kommentare"
                        :active-tab="activeTab"
                        :count="editedService.comments?.length ?? 0"
                    />
                </TabHeaders>
            </template>
            <form
                id="serviceEditorForm"
                class="service-editor-form"
                aria-label="Veranstaltung bearbeiten"
                @submit.prevent="saveService(true)"
            >
                <Tabs>
                    <Tab
                        id="home"
                        :active-tab="activeTab"
                    >
                        <HomeTab
                            :service="editedService"
                            :locations="locations"
                            :cities="availableCities"
                            :liturgy-info="liturgyInfo"
                            :tags="tags"
                            :service-groups="serviceGroups"
                        />
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'event'"
                        id="recurrence"
                        :active-tab="activeTab"
                    >
                        <RecurrenceTab :service="editedService" />
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'service'"
                        id="people"
                        :active-tab="activeTab"
                    >
                        <PeopleTab
                            v-if="peopleLoaded && ministriesLoaded"
                            :service="service"
                            :teams="lists.teams"
                            :people="lists.users"
                            :ministries="lists.ministries"
                            @count="updatePeopleCounter"
                        />
                        <div
                            v-else-if="peopleError"
                            class="alert alert-warning"
                            role="alert"
                        >
                            {{ peopleError }}
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-secondary ms-2"
                                @click="loadPeopleLists"
                            >
                                Mitwirkende erneut laden
                            </button>
                        </div>
                        <div
                            v-else
                            class="tab-loader"
                        >
                            <span class="mdi mdi-spin mdi-loading" />
                        </div>
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'service'"
                        id="offerings"
                        :active-tab="activeTab"
                    >
                        <OfferingsTab :service="service" />
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'service'"
                        id="rites"
                        :active-tab="activeTab"
                    >
                        <RitesTab :service="service" />
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'service'"
                        id="cc"
                        :active-tab="activeTab"
                    >
                        <CCTab :service="service" />
                    </Tab>
                    <Tab
                        v-if="editedService.event_class == 'service' && hasStreaming"
                        id="streaming"
                        :active-tab="activeTab"
                    >
                        <StreamingTab :service="service" />
                    </Tab>
                    <Tab
                        id="registrations"
                        :active-tab="activeTab"
                    >
                        <RegistrationsTab :service="service" />
                    </Tab>
                    <Tab
                        id="attachments"
                        :active-tab="activeTab"
                    >
                        <AttachmentsTab
                            :service="service"
                            :liturgy-sheets="liturgySheets"
                            :files="files"
                            :offering-certificate="offeringCertificate"
                        />
                    </Tab>
                    <Tab
                        id="comments"
                        :active-tab="activeTab"
                    >
                        <CommentsTab :service="service" />
                    </Tab>
                </Tabs>
            </form>
        </admin-layout>
    </div>
</template>

<script>
import TabHeaders from '../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../components/Ui/tabs/tabHeader.vue'
import Tabs from '../components/Ui/tabs/tabs.vue'
import Tab from '../components/Ui/tabs/tab.vue'
import HomeTab from '../components/ServiceEditor/tabs/HomeTab.vue'
import OfferingsTab from '../components/ServiceEditor/tabs/OfferingsTab.vue'
import CCTab from '../components/ServiceEditor/tabs/CCTab.vue'
import StreamingTab from '../components/ServiceEditor/tabs/StreamingTab.vue'
import RitesTab from '../components/ServiceEditor/tabs/RitesTab.vue'
import AttachmentsTab from '../components/ServiceEditor/tabs/AttachmentsTab.vue'
import PeopleTab from '../components/ServiceEditor/tabs/PeopleTab.vue'
import CommentsTab from '../components/ServiceEditor/tabs/CommentsTab.vue'
import RegistrationsTab from '../components/ServiceEditor/tabs/RegistrationsTab.vue'
import RecurrenceTab from '../components/ServiceEditor/tabs/RecurrenceTab.vue'
import { Link as InertiaLink } from '@inertiajs/vue3'
import { resolveApiClient } from '../components/Ui/apiClient.js'

/** Maximale Wartezeit für die Stammdatenabfragen des Editors in Millisekunden. */
const API_REQUEST_TIMEOUT_MS = 15000

/** Hinweis auf das harte Neuladen der Seite bei weiterhin bestehenden Ladefehlern. */
const HARD_RELOAD_HINT = 'Bleibt die Meldung bestehen, laden Sie die Seite mit Strg+F5 hart neu.'

/** @typedef {import('../components/ServiceEditor/types.d.ts').ServicePerson} ServicePerson */
/** @typedef {import('../components/ServiceEditor/types.d.ts').ServiceAttachment} ServiceAttachment */
/** @typedef {import('../components/ServiceEditor/types.d.ts').LiturgySheet} LiturgySheet */

/** Ein Mitwirkender, der im Editor bereits als Objekt oder noch als Kennung vorliegt. */
/** @typedef {ServicePerson | number | string} ServiceParticipant */

/**
 * Veranstaltungsdaten in der Form, wie sie der Editor verarbeitet.
 *
 * @typedef {{ [key: string]: unknown,
 *   id?: number|string,
 *   slug?: string,
 *   event_class?: string,
 *   alt_liturgy_date?: string|null,
 *   pastors?: ServiceParticipant[],
 *   organists?: ServiceParticipant[],
 *   sacristans?: ServiceParticipant[],
 *   tags?: ServicePerson[],
 *   service_groups?: ServicePerson[],
 *   city?: { hasGoogleToken?: boolean }|null,
 *   related_cities?: Array<number|string|{id: number|string}>,
 *   ministriesByCategory?: Record<string, ServiceParticipant[]>,
 *   attachments?: ServiceAttachment[],
 *   liturgy_blocks?: unknown[],
 *   konfiapp_event_qr?: unknown,
 *   funerals?: unknown[],
 *   baptisms?: unknown[],
 *   weddings?: unknown[],
 *   seating?: { count?: number }|null,
 *   comments?: unknown[] }} ServiceEditorRecord
 */

/** Ein Begriff aus der Liste der Dienste. */
/** @typedef {{ category: string }} MinistryOption */

/** Antwort der API zur Auswahl von Mitwirkenden. */
/** @typedef {{ users: ServicePerson[], teams: ServicePerson[] }} PeopleSelectResponse */

/**
 * Datenpaket, das beim Speichern an die Anwendung gesendet wird.
 *
 * @typedef {{ [key: string]: unknown,
 *   alt_liturgy_date: string|null,
 *   participants: {
 *     P: Array<number|string>,
 *     O: Array<number|string>,
 *     M: Array<number|string>
 *   },
 *   ministries: Record<number, { description: string, people: Array<number|string> }>,
 *   tags: Array<number|string>,
 *   serviceGroups: Array<number|string>,
 *   closeAfterSaving?: number,
 *   attachments?: Array<unknown>,
 *   attachment_text?: string[] }} ServiceUpdatePayload
 */

export default {
    name: 'ServiceEditor',
    components: {
        InertiaLink,
        RecurrenceTab,
        RegistrationsTab,
        CommentsTab,
        PeopleTab,
        AttachmentsTab,
        RitesTab,
        StreamingTab,
        CCTab,
        OfferingsTab,
        HomeTab,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
    },
    /**
     * Reaktivitätsbrücke zu den Mitwirkenden-Listen für die Unterkomponenten.
     *
     * @returns {{ lists: { users: ServicePerson[], teams: ServicePerson[], ministries: MinistryOption[] } }}
     */
    provide() {
        /** @type {{ users: ServicePerson[], teams: ServicePerson[], ministries: MinistryOption[] }} */
        const lists = { users: [], teams: [], ministries: [] }

        Object.defineProperty(lists, 'users', {
            enumerable: true,
            /**
             * Gibt die Liste der Benutzer zurück.
             */
            get: () => this.lists.users,
        })
        Object.defineProperty(lists, 'teams', {
            enumerable: true,
            /**
             * Gibt die Liste der Teams zurück.
             */
            get: () => this.lists.teams,
        })
        Object.defineProperty(lists, 'ministries', {
            enumerable: true,
            /**
             * Gibt die Liste der Dienste zurück.
             */
            get: () => this.lists.ministries,
        })
        return {
            lists,
        }
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        tab: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        locations: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        tags: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        serviceGroups: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        liturgySheets: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            required: true,
        },
        backRoute: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            required: true,
        },
        availableCities: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        liturgyInfo: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        adsConfig: {
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Objekt.
             */
            default: () => ({}),
        },
        adChannels: {
            type: Object,
            /**
             * Liefert als Standardwert ein leeres Objekt.
             */
            default: () => ({}),
        },
        offeringCertificate: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
    },
    /**
     * Initialer Zustand des Veranstaltungseditors.
     *
     * @returns {{
     *   apiToken: string,
     *   activeTab: string,
     *   editedService: ServiceEditorRecord,
     *   files: { attachments: Array<ServiceAttachment|null>, attachment_text: string[] },
     *   counted: number,
     *   peopleCount: number,
     *   peopleLoaded: boolean,
     *   ministriesLoaded: boolean,
     *   peopleError: string,
     *   peopleListsRequestVersion: number,
     *   lists: { users: ServicePerson[], teams: ServicePerson[], ministries: MinistryOption[] }
     * }}
     */
    data() {
        const record = /** @type {ServiceEditorRecord} */ (this.service)
        const relatedCities = record.related_cities ?? []
        relatedCities.forEach((city, index) => {
            if (city && typeof city === 'object') {
                relatedCities[index] = city.id
            }
        })
        record.related_cities = relatedCities

        const myService = record
        myService.event_class = myService.event_class || 'service'

        const currentUser = /** @type {{ data?: { api_token?: string } }} */ (
            this.$page.props.currentUser ?? {}
        )

        return {
            apiToken: currentUser.data?.api_token ?? '',
            activeTab: this.tab ?? '',
            editedService: myService,
            files: { attachments: [null], attachment_text: [''] },
            counted: 0,
            peopleCount: 0,
            peopleLoaded: false,
            ministriesLoaded: false,
            peopleError: '',
            peopleListsRequestVersion: 0,
            lists: {
                users: [],
                teams: [],
                ministries: [],
            },
        }
    },
    computed: {
        /**
         * Ob für die Gemeinde des Gottesdienstes ein Google-Token für Streaming vorliegt.
         *
         * @returns {boolean} Wahr, wenn ein gespeicherter Gottesdienst und ein Token vorhanden sind.
         */
        hasStreaming() {
            return Boolean(this.editedService.id && this.editedService.city?.hasGoogleToken)
        },
        /**
         * Ob unter den Anhängen Bekanntgaben vorhanden sind.
         *
         * @returns {boolean} Wahr, wenn Bekanntgaben vorhanden sind.
         */
        hasAnnouncements() {
            if (!this.editedService.id) return false
            const attachments = this.editedService.attachments ?? []
            return attachments.some((attachment) => attachment.title === 'Bekanntgaben')
        },
    },
    created() {
        this.normalizeServiceArrays(/** @type {ServiceEditorRecord} */ (this.service))
    },
    mounted() {
        void this.loadPeopleLists()
        this.updatePeopleCounter()
    },
    methods: {
        /**
         * Lädt Personen, Teams und Dienste parallel und unabhängig voneinander.
         *
         * Bereits geladene Listen bleiben bei einem Fehler erhalten; ungültige oder
         * verspätete Antworten überschreiben keine vorhandenen Daten.
         *
         * @returns {Promise<void>} Abschluss des Ladevorgangs.
         */
        async loadPeopleLists() {
            const requestVersion = ++this.peopleListsRequestVersion
            this.peopleError = ''
            this.$forceUpdate()
            const api = resolveApiClient(this.$api)
            const requestConfig = { timeout: API_REQUEST_TIMEOUT_MS }
            let peopleFailed = false
            let ministriesFailed = false

            const peopleRequest = api
                .get(route('api.people.select'), requestConfig)
                .then((response) => {
                    if (requestVersion !== this.peopleListsRequestVersion) return
                    const data = /** @type {Partial<PeopleSelectResponse> | null} */ (
                        response?.data ?? null
                    )
                    if (!data || !Array.isArray(data.users) || !Array.isArray(data.teams)) {
                        peopleFailed = true
                        return
                    }
                    this.lists.users = data.users
                    this.lists.teams = data.teams
                    this.peopleLoaded = true
                })
                .catch((error) => {
                    if (requestVersion !== this.peopleListsRequestVersion) return
                    peopleFailed = true
                    console.error('[Pfarrplaner] People select load failed', { error })
                })
            const ministriesRequest = api
                .get(route('api.ministries.list'), requestConfig)
                .then((response) => {
                    if (requestVersion !== this.peopleListsRequestVersion) return
                    const ministries = response?.data
                    if (!Array.isArray(ministries)) {
                        ministriesFailed = true
                        return
                    }
                    this.lists.ministries = /** @type {MinistryOption[]} */ (ministries)
                    this.ministriesLoaded = true
                })
                .catch((error) => {
                    if (requestVersion !== this.peopleListsRequestVersion) return
                    ministriesFailed = true
                    console.error('[Pfarrplaner] Ministries list load failed', { error })
                })

            await Promise.allSettled([peopleRequest, ministriesRequest])
            if (requestVersion !== this.peopleListsRequestVersion) return
            this.peopleError =
                peopleFailed || ministriesFailed
                    ? `Die Mitwirkenden konnten nicht vollständig geladen werden. Bitte versuchen Sie es erneut. ${HARD_RELOAD_HINT}`
                    : ''
            this.$forceUpdate()
        },
        /**
         * Stellt sicher, dass allerelationierten Arrays des Gottesdienstes Arrays sind.
         *
         * @param {ServiceEditorRecord} service Zu normalisierender Gottesdienst.
         * @returns {void}
         */
        normalizeServiceArrays(service) {
            ;[
                'pastors',
                'organists',
                'sacristans',
                'tags',
                'service_groups',
                'related_cities',
            ].forEach((key) => {
                if (!Array.isArray(service[key])) service[key] = []
            })

            if (!service.ministriesByCategory || Array.isArray(service.ministriesByCategory)) {
                service.ministriesByCategory = {}
            }
        },
        /**
         * Zählt die bereits ausgewählten Mitwirkenden.
         *
         * @returns {void}
         */
        updatePeopleCounter() {
            let count = 0
            const ministries = this.editedService.ministriesByCategory ?? {}

            ;[
                this.editedService.pastors ?? [],
                this.editedService.organists ?? [],
                this.editedService.sacristans ?? [],
            ].forEach((group) => {
                group.forEach((person) => {
                    if (isNaN(Number(person))) count++
                })
            })

            Object.keys(ministries).forEach((ministry) => {
                ministries[ministry]?.forEach((item) => {
                    if (isNaN(Number(item))) count++
                })
            })
            this.peopleCount = count
        },
        /**
         * Sendet die bearbeiteten Veranstaltungsdaten an die Anwendung.
         *
         * @param {boolean} closeAfterSaving Ob das Formular nach dem Speichern geschlossen wird.
         * @returns {void}
         */
        saveService(closeAfterSaving) {
            /** @type {ServiceUpdatePayload} */
            const record = {
                ...this.editedService,
                alt_liturgy_date: this.editedService.alt_liturgy_date
                    ? moment(this.editedService.alt_liturgy_date).format('DD.MM.YYYY')
                    : null,
                participants: {
                    P: this.extractParticipants(this.editedService.pastors ?? []),
                    O: this.extractParticipants(this.editedService.organists ?? []),
                    M: this.extractParticipants(this.editedService.sacristans ?? []),
                },
                ministries: {},
                tags: [],
                serviceGroups: [],
                ...this.files,
            }
            let ct = 0
            const ministriesByCategory = this.editedService.ministriesByCategory ?? {}
            Object.keys(ministriesByCategory).forEach((key) => {
                record.ministries[ct] = { description: key, people: [] }
                ministriesByCategory[key]?.forEach((person) => {
                    if (person && typeof person === 'object') {
                        record.ministries[ct]?.people.push(person.id)
                    }
                })
                ct++
            })
            this.editedService.tags?.forEach((tag) => {
                record.tags.push(tag.id)
            })
            this.editedService.service_groups?.forEach((group) => {
                record.serviceGroups.push(group.id)
            })

            record.closeAfterSaving = closeAfterSaving ? 1 : 0

            this.$inertia.patch(
                route('service.update', [this.editedService.slug]),
                /** @type {Record<string, import('@inertiajs/core').FormDataConvertible>} */ (
                    /** @type {unknown} */ (record)
                ),
                {
                    preserveState: false,
                },
            )
        },
        deleteService() {
            if (
                !confirm(
                    'Willst du diese Veranstaltung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            const slug = this.editedService.slug
            if (!slug) return

            this.$inertia.delete(route('service.destroy', { service: slug }), {
                preserveState: false,
            })
        },
        /**
         * Extrahiert die Kennungen aus einer Liste ausgewählter Mitwirkender.
         *
         * @param {ServiceParticipant[]} e Ausgewählte Mitwirkende.
         * @returns {Array<number|string>} Kennungen der Mitwirkenden.
         */
        extractParticipants(e) {
            /** @type {Array<number|string>} */
            const items = []
            e.forEach((person) => {
                if (person && typeof person === 'object') {
                    items.push(person.id)
                }
            })
            return items
        },
        /**
         * Zählt die zum Gottesdienst gehörenden Dateien und automatischen Anhänge.
         *
         * @returns {number} Anzahl der Anhänge.
         */
        countAttachments() {
            if (!this.editedService.slug) return 0
            let ctr = this.editedService.attachments?.length ?? 0
            if (this.editedService.liturgy_blocks?.length) {
                const sheets = /** @type {Record<string, LiturgySheet>} */ (this.liturgySheets)
                for (const sheetKey in sheets) {
                    const sheet = sheets[sheetKey]
                    if (sheet && !sheet.isNotAFile) ctr++
                }
            }
            if (this.editedService.konfiapp_event_qr) ctr++

            // default auto attachments:
            if (!this.hasAnnouncements) ctr++

            return ctr
        },
        cancelEdit() {
            if (
                confirm(
                    'Willst du dieses Formular wirklich schließen, ohne zu speichern? Alle deine Änderungen gehen dann verloren!',
                )
            ) {
                if (!this.backRoute) return
                window.location.href = this.backRoute
            }
        },
    },
}
</script>

<style scoped>
.service-editor-form {
    padding-bottom: 2rem;
}

.tab-loader {
    width: 100%;
    margin-top: 30vh;
    font-size: 8em;
    color: lightgray;
    text-align: center;
}
</style>
