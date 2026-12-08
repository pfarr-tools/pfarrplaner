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
    <div class="people-tab">
        <div class="row">
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.pastors"
                    name="participants[P][]"
                    :label="labels.pastor"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
                <button
                    v-if="myService.funerals?.length && funeralAvailabilityPools.length"
                    type="button"
                    class="btn btn-outline-primary btn-sm mt-2"
                    @click="openFuneralAvailability"
                >
                    <span
                        class="mdi mdi-calendar-check"
                        aria-hidden="true"
                    />
                    Beerdigungsverfügbarkeit prüfen
                </button>
                <div
                    v-if="funeralAvailabilityWarning"
                    class="alert alert-warning mt-2"
                    role="status"
                >
                    {{ funeralAvailabilityWarning }}
                </div>
                <FormCheck
                    v-model="myService.need_predicant"
                    name="need_predicant"
                    :label="'Für diesen Gottesdienst wird ein:e ' + labels.predicant + ' benötigt.'"
                />
            </div>
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.organists"
                    name="participants[O][]"
                    :label="labels.organist"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.sacristans"
                    name="participants[M][]"
                    :label="labels.sacristan"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
        </div>
        <Modal
            v-if="showFuneralAvailability"
            title="Beerdigungsverfügbarkeit prüfen"
            :allow-close="false"
            @close="closeFuneralAvailability"
            @cancel="closeFuneralAvailability"
        >
            <FormGroup
                v-if="funeralAvailabilityPools.length > 1"
                label="Vertretungspool"
            >
                <select
                    v-model="selectedFuneralPoolmasterId"
                    class="form-select"
                >
                    <option
                        v-for="pool in funeralAvailabilityPools"
                        :key="pool.id"
                        :value="pool.id"
                    >
                        {{ pool.pool.name }}
                    </option>
                </select>
            </FormGroup>
            <div
                v-if="funeralAvailabilityLoading"
                role="status"
                class="text-muted"
            >
                Verfügbarkeit wird geladen …
            </div>
            <div
                v-if="funeralAvailabilityError"
                class="alert alert-warning"
                role="alert"
            >
                {{ funeralAvailabilityError }}
            </div>
            <div
                v-if="funeralPastorContext && !funeralPastorContext.absent"
                class="alert alert-info"
            >
                Die zuständige Pfarrer:in ist derzeit nicht abwesend. Bitte verweisen Sie die
                Bestatter:in zur Terminvereinbarung direkt an diese Person.
                <FuneralContactDetails :person="funeralPastorContext.pastor" />
            </div>
            <div
                v-if="funeralAfterDutyDirectContact"
                class="alert alert-info"
            >
                Für diesen Zeitraum liegt keine passende Beerdigungsverfügbarkeit vor. Bitte
                verweisen Sie die Bestatter:in zur Terminvereinbarung direkt an die zuständige
                Pfarrer:in.
            </div>
            <div
                v-if="funeralAvailabilityWarning"
                class="alert alert-warning"
                role="status"
            >
                {{ funeralAvailabilityWarning }}
            </div>
            <FuneralAvailabilityCalendar
                v-if="funeralPastorContext?.absent && funeralAfterDutyDays.length"
                :model-value="funeralAfterDutyDays"
                :restrictions="funeralAfterDutyRestrictions"
                @select-date="selectFuneralAvailabilityDate"
            />
            <FuneralAvailabilityOverview
                v-if="
                    funeralAvailabilityMembers.length &&
                    !funeralAfterDutyDate &&
                    funeralPastorContext?.absent !== false
                "
                :members="funeralAvailabilityMembers"
                @select="assignPastorFromAvailability"
            />
        </Modal>
        <hr />
        <FormRadioGroup
            v-model="myService.wtc_category"
            name="wtc_category"
            label="Einstufung für Hauptamtliche mit AZE"
            :items="{
                '': 'ohne Kategorie',
                HG: 'Hauptgottesdienst',
                WG: 'Weiterer Gottesdienst',
            }"
        />
        <hr />
        <div>
            <label><span class="mdi mdi-account-multiple" /> Weitere Dienste</label>
        </div>
        <div class="row">
            <div class="col-md-6">
                <label>Dienstbeschreibung</label>
            </div>
            <div class="col-md-6">
                <label>Eingeteilte Personen</label>
            </div>
        </div>
        <MinistryRow
            v-for="(members, title, index) in myService.ministriesByCategory"
            :key="
                'ministry_rows' +
                Object.entries(myService.ministriesByCategory).length +
                '_' +
                index
            "
            v-model="myService.ministriesByCategory"
            :title="String(title)"
            :members="members"
            :index="Number(index)"
            :people="people"
            :teams="teams"
            :ministries="ministries"
            :include-teams-from-city="myService.city"
            :city="myService.city"
            @delete="deleteRow"
            @count="updatePeopleCounter"
        />
        <button
            class="btn btn-light btn-sm"
            @click.prevent.stop="addRow"
        >
            Reihe hinzufügen
        </button>
        <hr />
        <div>
            <button
                class="btn btn-light"
                title="Liste der Beteiligten ('Credits') kopieren"
                @click.prevent="copyCredits"
            >
                <span class="mdi mdi-content-copy" />
                <span class="d-none d-md-inline">Liste der Beteiligten ("Credits") kopieren</span>
            </button>
            <div
                v-if="creditsCopied"
                class="alert alert-info alert-dismissible fade show mt-2"
            >
                Die Liste der Beteiligten wurde in die Zwischenablage kopiert.
                <button
                    type="button"
                    class="close"
                    data-dismiss="alert"
                    aria-label="Close"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import PeopleSelect from '../../Ui/elements/PeopleSelect.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import MinistryRow from '../../Ui/elements/MinistryRow.vue'
import FormRadioGroup from '../../Ui/forms/FormRadioGroup.vue'
import FormGroup from '../../Ui/forms/FormGroup.vue'
import Modal from '../../Ui/modals/Modal.vue'
import FuneralAvailabilityCalendar from '../../FuneralAvailabilityCalendar.vue'
import FuneralAvailabilityOverview from '../../FuneralAvailabilityOverview.vue'
import FuneralContactDetails from '../../FuneralContactDetails.vue'
import { resolveApiClient } from '../../Ui/apiClient'
import { serializePlannerDateToBerlinDateString } from '../../../helpers/plannerDates'
import { DateTime } from 'luxon'

/**
 * Service fields used by the people editor.
 *
 * @typedef {Object} PeopleService
 * @property {import('../types').ServicePerson[]} pastors Assigned pastors.
 * @property {import('../types').ServicePerson[]} organists Assigned organists.
 * @property {import('../types').ServicePerson[]} sacristans Assigned sacristans.
 * @property {import('../types').MinistryCategories} ministriesByCategory People grouped by ministry.
 * @property {Record<string, unknown> & {id?: number | string, default_ministries?: string[]}} city City of the service.
 * @property {number | string} [id] Service identifier.
 * @property {string | Date | null} [date] Service date.
 * @property {unknown[]} [funerals] Attached funerals.
 * @property {{poolmaster_id: number | null, assigned_user_id: number} | null} [_poolmaster_assignment] Unsaved poolmaster assignment.
 * @property {boolean | number} need_predicant Whether a predicant is required.
 * @property {string} wtc_category WTC category of the service.
 * @property {string | null} [location] Regular location of the service.
 * @property {string | null} [special_location] Special location of the service.
 */

/** @typedef {{id: number, start: string, end: string, pool: {id: number, name: string}}} AvailabilityPoolmaster */
/** @typedef {{id: number, name: string, phone: string|null, email: string|null, status: string, available: boolean, reasons: Array<'absence'|'existing_service'|'manual_unavailability'>, time_windows: {morning: boolean, local_standard: boolean, afternoon: boolean}}} AvailabilityMember */
/** @typedef {{date: string, morning: boolean, local_standard: boolean, afternoon: boolean, reasons?: Array<'absence'|'existing_service'|'manual_unavailability'>}} AvailabilityDay */
/** @typedef {'absence'|'existing_service'|'manual_unavailability'} AvailabilityRestriction */
/** @typedef {{absent: boolean, absence_end: string|null, pastor: {id: number|string, name: string, phone?: string|null, email?: string|null}}} PastorAvailabilityContext */

export default {
    name: 'PeopleTab',
    components: {
        FormRadioGroup,
        MinistryRow,
        PeopleSelect,
        FormCheck,
        FormGroup,
        Modal,
        FuneralAvailabilityCalendar,
        FuneralAvailabilityOverview,
        FuneralContactDetails,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        locations: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        days: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        people: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        ministries: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        teams: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    emits: ['count'],
    data() {
        const myService = /** @type {PeopleService} */ (this.service)
        const ministriesByCategory =
            /** @type {import('../types').MinistryCategories & {length?: number}} */ (
                myService.ministriesByCategory
            )
        if (!ministriesByCategory || ministriesByCategory.length === 0)
            myService.ministriesByCategory = {}
        if (Array.isArray(myService.ministriesByCategory)) myService.ministriesByCategory = {}
        if (!myService.ministriesByCategory) myService.ministriesByCategory = {}
        /** @type {string[]} */
        const defaultMinistries =
            /** @type {string[]} */ (myService.city['default_ministries']) || []
        defaultMinistries.forEach((ministry) => {
            if (
                myService.ministriesByCategory[ministry] === undefined ||
                myService.ministriesByCategory[ministry] === null
            )
                myService.ministriesByCategory[ministry] = []
        })

        return {
            myService,
            myLocation: myService.location || myService.special_location,
            locationUpdating: false,
            creditsCopied: false,
            funeralAvailabilityPools: /** @type {AvailabilityPoolmaster[]} */ ([]),
            selectedFuneralPoolmasterId: /** @type {number|null} */ (null),
            funeralAvailabilityMembers: /** @type {AvailabilityMember[]} */ ([]),
            funeralAfterDutyDays: /** @type {AvailabilityDay[]} */ ([]),
            funeralAfterDutyDirectContact: false,
            funeralPastorContext: /** @type {PastorAvailabilityContext|null} */ (null),
            funeralAvailabilityLoading: false,
            funeralAvailabilityError: '',
            funeralAvailabilityWarning: '',
            showFuneralAvailability: false,
            poolOptionsRequestVersion: 0,
            funeralAvailabilityRequestVersion: 0,
        }
    },
    computed: {
        /**
         * Localized role labels provided by Inertia.
         *
         * @returns {import('../types').ServiceLabels} Role labels.
         */
        labels() {
            return /** @type {import('../types').ServiceLabels} */ (this.$page.props.labels)
        },
        /**
         * Liefert Gründe für automatische Einschränkungen im Kalender.
         *
         * @returns {Record<string, AvailabilityRestriction[]>} Einschränkungen nach Datum.
         */
        funeralAfterDutyRestrictions() {
            return /** @type {Record<string, AvailabilityRestriction[]>} */ (
                Object.fromEntries(
                    this.funeralAfterDutyDays
                        .filter((day) => day.reasons?.length)
                        .map((day) => [day.date, day.reasons]),
                )
            )
        },
        /**
         * Prüft, ob der ungespeicherte Gottesdiensttermin nach dem Dienstende liegt.
         *
         * @returns {boolean} Termin nach Dienstende.
         */
        funeralAfterDutyDate() {
            const pool = this.selectedFuneralPool
            const date = serializePlannerDateToBerlinDateString(this.myService.date)
            return Boolean(pool?.end && date > pool.end)
        },
        /**
         * Liefert den aktuell ausgewählten Poolmaster-Dienst.
         *
         * @returns {AvailabilityPoolmaster|null} Dienst.
         */
        selectedFuneralPool() {
            return (
                this.funeralAvailabilityPools.find(
                    (pool) => Number(pool.id) === Number(this.selectedFuneralPoolmasterId),
                ) ?? null
            )
        },
    },
    watch: {
        'myService.city.id'() {
            this.loadFuneralAvailabilityPools()
        },
        selectedFuneralPoolmasterId() {
            if (this.showFuneralAvailability) this.loadFuneralAvailability()
        },
    },
    mounted() {
        this.loadFuneralAvailabilityPools()
    },
    methods: {
        /**
         * Liefert den API-Client der ServiceEditor-Seite.
         *
         * @returns {import('axios').AxiosInstance} API-Client.
         */
        apiClient() {
            return resolveApiClient(this.$api)
        },
        /**
         * Lädt aktive, gemeinderelevante Poolmaster-Dienste.
         *
         * @returns {Promise<void>} Abschluss der Abfrage.
         */
        async loadFuneralAvailabilityPools() {
            const requestVersion = ++this.poolOptionsRequestVersion
            this.funeralAvailabilityPools = []
            this.selectedFuneralPoolmasterId = null
            if (!this.myService.funerals?.length || !this.myService.city?.id) return

            try {
                const response = await this.apiClient().get(
                    route('api.funeral-availability.pools', { city: this.myService.city.id }),
                )
                if (requestVersion !== this.poolOptionsRequestVersion) return
                this.funeralAvailabilityPools = response.data.pools
                if (this.funeralAvailabilityPools.length === 1) {
                    const solePool = this.funeralAvailabilityPools[0]
                    if (solePool) this.selectedFuneralPoolmasterId = solePool.id
                }
            } catch {
                if (requestVersion === this.poolOptionsRequestVersion) {
                    this.funeralAvailabilityError =
                        'Die aktiven Poolmaster-Dienste konnten nicht geladen werden.'
                }
            }
        },
        /**
         * Öffnet die gemeinsame Verfügbarkeitsübersicht.
         *
         * @returns {void}
         */
        openFuneralAvailability() {
            this.showFuneralAvailability = true
            this.funeralAvailabilityWarning = ''
            this.loadFuneralAvailability()
        },
        /**
         * Schließt das Modal ohne den Formularzustand zu ändern.
         *
         * @returns {void}
         */
        closeFuneralAvailability() {
            this.showFuneralAvailability = false
        },
        /**
         * Prüft Status und lädt Kalender oder Poolmitglieder für den Formulartermin.
         *
         * @returns {Promise<void>} Abschluss der Verfügbarkeitsabfrage.
         */
        async loadFuneralAvailability() {
            const requestVersion = ++this.funeralAvailabilityRequestVersion
            this.funeralAvailabilityMembers = []
            this.funeralAfterDutyDays = []
            this.funeralAfterDutyDirectContact = false
            this.funeralAvailabilityError = ''
            const pool = this.selectedFuneralPool
            const cityId = this.myService.city?.id
            if (!pool || !cityId) return

            this.funeralAvailabilityLoading = true
            const pastor = this.myService.pastors?.[0] ?? null
            const api = this.apiClient()
            try {
                if (pastor?.id) {
                    const context = await api.get(
                        route('api.funeral-availability.pastor-context', {
                            poolmaster: pool.id,
                            city: cityId,
                            pastor: pastor.id,
                        }),
                    )
                    if (requestVersion !== this.funeralAvailabilityRequestVersion) return
                    this.funeralPastorContext = context.data
                    if (!context.data.absent) return
                } else {
                    this.funeralPastorContext = null
                }

                const date = serializePlannerDateToBerlinDateString(this.myService.date)
                if (date > pool.end) {
                    if (this.isOutsideAfterDutyHorizon(date, pool.end)) {
                        this.funeralAfterDutyDirectContact = true
                        return
                    }
                    if (!pastor?.id) {
                        this.funeralAfterDutyDirectContact = true
                        return
                    }
                    const response = await api.get(
                        route('api.funeral-availability.after-duty', {
                            poolmaster: pool.id,
                            city: cityId,
                            pastor: pastor.id,
                        }),
                    )
                    if (requestVersion !== this.funeralAvailabilityRequestVersion) return
                    this.funeralAfterDutyDays = response.data.days
                    this.funeralAfterDutyDirectContact = response.data.direct_contact_required
                    return
                }

                const response = await api.get(
                    route('api.funeral-availability.members', {
                        poolmaster: pool.id,
                        city: cityId,
                        date,
                        exclude_service_id: this.myService.id,
                    }),
                )
                if (requestVersion !== this.funeralAvailabilityRequestVersion) return
                this.funeralAvailabilityMembers = response.data.users
            } catch {
                if (requestVersion === this.funeralAvailabilityRequestVersion) {
                    this.funeralAvailabilityError = 'Die Verfügbarkeitsabfrage ist fehlgeschlagen.'
                }
            } finally {
                if (requestVersion === this.funeralAvailabilityRequestVersion) {
                    this.funeralAvailabilityLoading = false
                }
            }
        },
        /**
         * Prüft den 14-Kalendertage-Horizont nach Dienstende.
         *
         * @param {string} date Geprüfter Kalendertag.
         * @param {string} endDate Dienstende.
         * @returns {boolean} Ob der Termin außerhalb des Horizonts liegt.
         */
        isOutsideAfterDutyHorizon(date, endDate) {
            const end = new Date(`${endDate}T00:00:00Z`)
            end.setUTCDate(end.getUTCDate() + 14)
            return date > end.toISOString().slice(0, 10)
        },
        /**
         * Übernimmt ein verfügbares Kalenderdatum in den ungespeicherten Dienst.
         *
         * @param {string} date ISO-Kalendertag.
         * @returns {void}
         */
        selectFuneralAvailabilityDate(date) {
            const current = DateTime.fromISO(String(this.myService.date), {
                setZone: true,
            }).setZone('Europe/Berlin')
            const day = DateTime.fromISO(date, { zone: 'Europe/Berlin' })
            this.myService.date = day
                .set({ hour: current.hour, minute: current.minute, second: current.second })
                .toUTC()
                .toISO()
        },
        /**
         * Übernimmt eine Pfarrer:in in den noch nicht gespeicherten Formularzustand.
         *
         * @param {AvailabilityMember} member Ausgewählte Person.
         * @returns {void}
         */
        assignPastorFromAvailability(member) {
            this.myService.pastors = [
                {
                    id: member.id,
                    name: member.name,
                },
            ]
            this.myService._poolmaster_assignment = {
                poolmaster_id: this.selectedFuneralPoolmasterId,
                assigned_user_id: member.id,
            }
            this.funeralAvailabilityWarning =
                member.available === false
                    ? 'Die ausgewählte Pfarrer:in ist als nicht verfügbar markiert. Die manuelle Einteilung bleibt möglich.'
                    : ''
            this.updatePeopleCounter()
            this.closeFuneralAvailability()
        },
        addRow() {
            this.myService.ministriesByCategory['Neuer Dienst'] = []
            this.$forceUpdate()
        },
        /**
         * Remove a ministry category from the service.
         *
         * @param {string} category Name of the ministry category.
         */
        deleteRow(category) {
            delete this.myService.ministriesByCategory[category]
            this.updatePeopleCounter()
            this.$forceUpdate()
        },
        /** Copy the list of involved people to the clipboard. */
        copyCredits() {
            /** @type {Record<string, string[]>} */
            const credits = { Liturgie: [], Orgel: [] }
            const sacristanKey = this.labels.sacristan.replaceAll(':in', '')
            credits[sacristanKey] = []
            const liturgyCredits = credits['Liturgie'] ?? []
            const organCredits = credits['Orgel'] ?? []
            const sacristanCredits = credits[sacristanKey] ?? []

            /** @type {import('../types').ServicePerson[]} */
            const pastors = this.myService.pastors || []
            pastors.forEach((person) => {
                liturgyCredits.push(person.name)
            })
            /** @type {import('../types').ServicePerson[]} */
            const organists = this.myService.organists || []
            organists.forEach((person) => {
                organCredits.push(person.name)
            })
            /** @type {import('../types').MinistryCategories} */
            const ministriesByCategory = this.myService.ministriesByCategory || {}
            Object.entries(ministriesByCategory).forEach(([category, people]) => {
                const names = credits[category] ?? []
                credits[category] = names
                people.forEach((person) => {
                    names.push(person.name)
                })
            })
            /** @type {import('../types').ServicePerson[]} */
            const sacristans = this.myService.sacristans || []
            sacristans.forEach((person) => {
                sacristanCredits.push(person.name)
            })

            /** @type {string[]} */
            const creditsText = []
            Object.entries(credits).forEach(([category, names]) => {
                creditsText.push(category + ': ' + names.join(', '))
            })
            navigator.clipboard.writeText(creditsText.join(' · ')).then(() => {
                this.creditsCopied = true
            })
        },
        updatePeopleCounter() {
            this.$emit('count')
        },
    },
}
</script>

<style scoped></style>
