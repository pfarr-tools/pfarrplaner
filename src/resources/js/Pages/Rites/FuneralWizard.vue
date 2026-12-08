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
    <admin-layout title="Bestattung hinzufügen">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                :disabled="!(funeral.city && funeral.location && funeral.date && funeral.name)"
                @click.prevent="createFuneral"
            >
                Erstellen
            </button>
        </template>
        <FormGroup label="Datum">
            <date-picker
                v-model="funeral.date"
                :config="myDatePickerConfig"
                iso-date
                @input="loadAvailabilityMembers"
            />
        </FormGroup>
        <FormSelectize
            v-model="funeral.city"
            :options="cities"
            name="city"
            id-key="id"
            title-key="name"
            label="Kirchengemeinde"
        />
        <LocationSelect
            v-model="funeral.location"
            :locations="locations"
            name="location"
            label="Ort"
            @set-location="setLocation"
        />
        <FormInput
            v-model="funeral.name"
            label="Verstorbene:r"
            placeholder="Nachname, Vorname"
            name="name"
        />
        <FormGroup
            :key="pastorUpdated"
            :label="labels.pastor"
        >
            <PeopleSelect
                v-model="funeral.pastor"
                :people="people"
                :city="{ id: funeral.city }"
                @update:model-value="loadAvailabilityMembers"
            />
        </FormGroup>
        <div v-if="selectedPastor">
            <FuneralContactDetails :person="selectedPastor" />
        </div>
        <div
            v-if="manualOverrideWarning"
            class="alert alert-warning mt-3"
            role="status"
        >
            {{ manualOverrideWarning }}
        </div>
        <div
            v-if="pastorContext && !pastorContext.absent"
            class="alert alert-info mt-3"
            role="status"
        >
            Die zuständige Pfarrer:in ist derzeit nicht abwesend. Bitte verweisen Sie die
            Bestatter:in zur Terminvereinbarung direkt an diese Person.
        </div>
        <div v-if="availabilityPools.length">
            <hr />
            <h3><span class="mdi mdi-pool" /> Poolmaster:innen-Verfügbarkeit</h3>
            <p
                v-if="availabilityPools.length === 1"
                class="text-muted"
            >
                Pool „{{ availabilityPool?.pool.name }}“, Dienst bis
                {{ moment(availabilityPool?.end).format('DD.MM.YYYY') }}.
            </p>
            <FormGroup
                v-else
                label="Vertretungspool"
            >
                <select
                    v-model="selectedPoolmasterId"
                    class="form-select"
                >
                    <option :value="null">Bitte Pool auswählen</option>
                    <option
                        v-for="pool in availabilityPools"
                        :key="pool.id"
                        :value="pool.id"
                    >
                        {{ pool.pool.name }}
                    </option>
                </select>
            </FormGroup>
            <p
                v-if="!funeral.date"
                class="alert alert-info"
            >
                Vorläufige Orientierung: Wählen Sie ein Datum, um die Verfügbarkeit für diesen Tag
                zu prüfen.
            </p>
            <div
                v-if="availabilityLoading"
                class="text-muted"
                role="status"
            >
                Verfügbarkeit wird geladen …
            </div>
            <div
                v-if="availabilityError"
                class="alert alert-warning"
                role="alert"
            >
                {{ availabilityError }} Die Beerdigung kann weiterhin manuell angelegt werden.
            </div>
            <div
                v-if="pastorContext?.absent && afterDutyDirectContact"
                class="alert alert-info"
            >
                Für die Zeit nach dem Poolmaster:innen-Dienst liegt keine passende
                Beerdigungsverfügbarkeit vor. Bitte verweisen Sie die Bestatter:in zur
                Terminvereinbarung direkt an die zuständige Pfarrer:in.
            </div>
            <div
                v-if="outsideAfterDutyHorizon"
                class="alert alert-info"
            >
                Dieser Termin liegt mehr als 14 Kalendertage nach dem Ende Ihres Dienstes. Bitte
                verweisen Sie die Bestatter:in zur Terminvereinbarung direkt an die zuständige
                Pfarrer:in.
            </div>
            <div
                v-if="pastorContext?.absent && afterDutyDays.length"
                class="mb-3"
            >
                <h4>Beerdigungsverfügbarkeit nach der Abwesenheit</h4>
                <p class="text-muted">
                    Ende der Abwesenheit:
                    {{ moment(pastorContext.absence_end).format('DD.MM.YYYY') }}. Wählen Sie ein
                    verfügbares Datum; eine Uhrzeit wird nicht festgelegt.
                </p>
                <FuneralAvailabilityCalendar
                    :model-value="afterDutyDays"
                    :restrictions="afterDutyRestrictions"
                    @select-date="selectAvailabilityDate"
                />
            </div>
            <FuneralAvailabilityOverview
                v-if="
                    availabilityMembers.length &&
                    (!selectedPastor || pastorContext?.absent) &&
                    !afterDutyDate
                "
                :members="availabilityMembers"
                @select="setPastor"
            />
        </div>
    </admin-layout>
</template>

<script>
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import LocationSelect from '../../components/Ui/elements/LocationSelect.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
import FuneralContactDetails from '../../components/FuneralContactDetails.vue'
import FuneralAvailabilityCalendar from '../../components/FuneralAvailabilityCalendar.vue'
import FuneralAvailabilityOverview from '../../components/FuneralAvailabilityOverview.vue'
import { resolveApiClient } from '../../components/Ui/apiClient'

/** @typedef {{id: number|string, name: string, phone?: string|null, email?: string|null, data?: FuneralPerson, available?: boolean}} FuneralPerson */
/** @typedef {{id: number, start: string, end: string, pool: {id: number, name: string}}} AvailabilityPoolmaster */
/** @typedef {{id: number, name: string, phone: string|null, email: string|null, status: string, available: boolean, reasons: Array<'absence'|'existing_service'|'manual_unavailability'>, time_windows: {morning: boolean, local_standard: boolean, afternoon: boolean}}} AvailabilityMember */
/** @typedef {{date: string, morning: boolean, local_standard: boolean, afternoon: boolean, reasons?: Array<'absence'|'existing_service'|'manual_unavailability'>}} AvailabilityDay */
/** @typedef {'absence'|'existing_service'|'manual_unavailability'} AvailabilityRestriction */
/** @typedef {{absent: boolean, absence_end: string|null, pastor: FuneralPerson}} PastorAvailabilityContext */
/** @typedef {{date: string|null, city: number|string|null, location: number|null, name: string|null, pastor: FuneralPerson[], _poolmaster_assignment?: {poolmaster_id: number|null, assigned_user_id: number}|null}} FuneralWizardForm */

export default {
    name: 'FuneralWizard',
    components: {
        PeopleSelect,
        FormInput,
        LocationSelect,
        FormGroup,
        FormSelectize,
        FuneralContactDetails,
        FuneralAvailabilityCalendar,
        FuneralAvailabilityOverview,
    },
    props: {
        cities: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        locations: {
            /** @type {import('vue').PropType<Array<Record<string, unknown>>>} */
            type: Array,
            required: true,
        },
        people: {
            /** @type {import('vue').PropType<FuneralPerson[]>} */
            type: Array,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        const funeral = /** @type {FuneralWizardForm} */ ({
            date: null,
            city: null,
            location: null,
            name: null,
            pastor: [
                /** @type {FuneralPerson} */ (/** @type {unknown} */ (pageProps.currentUser.data)),
            ],
            _poolmaster_assignment: null,
        })

        return {
            myDatePickerConfig: {
                format: 'DD.MM.YYYY HH:mm',
                locale: 'de',
            },
            funeral,
            poolsUpdated: 0,
            pastorUpdated: 0,
            availabilityPools: /** @type {AvailabilityPoolmaster[]} */ ([]),
            selectedPoolmasterId: /** @type {number|null} */ (null),
            availabilityMembers: /** @type {AvailabilityMember[]} */ ([]),
            availabilityLoading: false,
            pastorContextLoading: false,
            pastorContext: /** @type {PastorAvailabilityContext|null} */ (null),
            afterDutyDays: /** @type {AvailabilityDay[]} */ ([]),
            afterDutyDirectContact: false,
            manualOverrideWarning: '',
            availabilityError: '',
            poolRequestVersion: 0,
            availabilityRequestVersion: 0,
            pastorContextRequestVersion: 0,
            afterDutyRequestVersion: 0,
        }
    },
    computed: {
        /**
         * Liefert die Beschriftungen aus den Inertia-Seiten-Props.
         *
         * @returns {import('../Inputs/Types/PageTypes').PageLabels} Beschriftungen.
         */
        labels() {
            const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return pageProps.labels
        },
        /**
         * Liefert die regulär zuständige Pfarrer:in aus dem Auswahlfeld.
         *
         * @returns {FuneralPerson|null} Ausgewählte Person.
         */
        selectedPastor() {
            const person = this.funeral.pastor?.[0]
            if (!person) return null
            return person.data ?? person
        },
        /**
         * Liefert den für die ausgewählte Gemeinde gewählten aktiven Dienst.
         *
         * @returns {AvailabilityPoolmaster|null} Ausgewählter Poolmaster-Dienst.
         */
        availabilityPool() {
            return (
                this.availabilityPools.find(
                    (pool) => Number(pool.id) === Number(this.selectedPoolmasterId),
                ) ?? null
            )
        },
        /**
         * Prüft, ob der gewählte Termin nach dem aktiven Dienstende liegt.
         *
         * @returns {boolean} Termin nach Dienstende.
         */
        afterDutyDate() {
            if (!this.funeral.date || !this.availabilityPool) return false
            return String(this.funeral.date).slice(0, 10) > this.availabilityPool.end
        },
        /**
         * Prüft, ob der gewählte Termin außerhalb des 14-Tage-Planungshorizonts liegt.
         *
         * @returns {boolean} Termin jenseits des Planungshorizonts.
         */
        outsideAfterDutyHorizon() {
            if (!this.afterDutyDate || !this.availabilityPool) return false
            const end = new Date(`${this.availabilityPool.end}T00:00:00Z`)
            end.setUTCDate(end.getUTCDate() + 14)
            return String(this.funeral.date).slice(0, 10) > end.toISOString().slice(0, 10)
        },
        /**
         * Liefert automatische Gründe für die schreibgeschützte Verfügbarkeitsansicht.
         *
         * @returns {Record<string, AvailabilityRestriction[]>} Einschränkungen nach Datum.
         */
        afterDutyRestrictions() {
            return /** @type {Record<string, AvailabilityRestriction[]>} */ (
                Object.fromEntries(
                    this.afterDutyDays
                        .filter((day) => day.reasons?.length)
                        .map((day) => [day.date, day.reasons]),
                )
            )
        },
    },
    watch: {
        'funeral.city'() {
            this.loadAvailabilityPools()
        },
        'funeral.date'() {
            this.loadAvailabilityMembers()
        },
        selectedPoolmasterId() {
            this.loadAvailabilityMembers()
            this.loadPastorContext()
        },
        selectedPastor() {
            this.loadPastorContext()
        },
    },
    methods: {
        /**
         * Übernimmt die ausgewählte Gemeinde.
         *
         * @param {number} e Orts-ID.
         * @returns {void}
         */
        setLocation(e) {
            this.funeral.location = e
        },
        /**
         * Legt die Beerdigung aus den Wizard-Angaben an.
         *
         * @returns {void}
         */
        createFuneral() {
            this.$inertia.post(
                route('funerals.wizard.save'),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.funeral)
                ),
            )
        },
        /**
         * Lädt nur die für Gemeinde und aktuellen Dienst passenden Pools.
         *
         * @returns {Promise<void>} Abschluss der Poolabfrage.
         */
        async loadAvailabilityPools() {
            const requestVersion = ++this.poolRequestVersion
            this.availabilityRequestVersion++
            this.pastorContextRequestVersion++
            this.afterDutyRequestVersion++
            this.availabilityPools = []
            this.availabilityMembers = []
            this.availabilityLoading = false
            this.pastorContext = null
            this.afterDutyDays = []
            this.afterDutyDirectContact = false
            this.selectedPoolmasterId = null
            this.availabilityError = ''
            if (!this.funeral.city) return

            const api = resolveApiClient(this.$api)
            try {
                const response = await api.get(
                    route('api.funeral-availability.pools', { city: this.funeral.city }),
                )
                if (requestVersion !== this.poolRequestVersion) return
                this.availabilityPools = response.data.pools
                if (this.availabilityPools.length === 1) {
                    const solePool = this.availabilityPools[0]
                    if (solePool) {
                        this.selectedPoolmasterId = solePool.id
                        this.loadPastorContext()
                    }
                }
                this.poolsUpdated++
            } catch {
                if (requestVersion === this.poolRequestVersion) {
                    this.availabilityError =
                        'Die Poolmaster:innen-Verfügbarkeit konnte nicht geladen werden.'
                }
            }
        },
        /**
         * Lädt tagesaktuelle Verfügbarkeit für den ausgewählten Pool.
         *
         * Ohne Datum wird der heutige Status als vorläufige Orientierung gezeigt.
         *
         * @returns {Promise<void>} Abschluss der Verfügbarkeitsabfrage.
         */
        async loadAvailabilityMembers() {
            const requestVersion = ++this.availabilityRequestVersion
            this.availabilityMembers = []
            this.availabilityError = ''
            this.availabilityLoading = false
            if (!this.availabilityPool || !this.funeral.city) return

            const selectedDate = this.funeral.date
                ? String(this.funeral.date).substring(0, 10)
                : this.todayBerlinDate()
            this.availabilityLoading = true
            const api = resolveApiClient(this.$api)
            try {
                const response = await api.get(
                    route('api.funeral-availability.members', {
                        poolmaster: this.selectedPoolmasterId,
                        city: this.funeral.city,
                        date: selectedDate,
                    }),
                )
                if (requestVersion !== this.availabilityRequestVersion) return
                this.availabilityMembers = response.data.users
                this.poolsUpdated++
            } catch {
                if (requestVersion === this.availabilityRequestVersion) {
                    this.availabilityError = 'Die Verfügbarkeitsabfrage ist fehlgeschlagen.'
                }
            } finally {
                if (requestVersion === this.availabilityRequestVersion) {
                    this.availabilityLoading = false
                }
            }
        },
        /**
         * Prüft serverseitig, ob die regulär zuständige Pfarrer:in abwesend ist.
         *
         * @returns {Promise<void>} Abschluss der Kontextabfrage.
         */
        async loadPastorContext() {
            const requestVersion = ++this.pastorContextRequestVersion
            this.afterDutyRequestVersion++
            this.pastorContext = null
            this.afterDutyDays = []
            this.afterDutyDirectContact = false
            if (!this.availabilityPool || !this.funeral.city || !this.selectedPastor?.id) return

            this.pastorContextLoading = true
            const api = resolveApiClient(this.$api)
            try {
                const response = await api.get(
                    route('api.funeral-availability.pastor-context', {
                        poolmaster: this.selectedPoolmasterId,
                        city: this.funeral.city,
                        pastor: this.selectedPastor.id,
                    }),
                )
                if (requestVersion !== this.pastorContextRequestVersion) return
                this.pastorContext = response.data
                if (response.data.absent) await this.loadAfterDutyAvailability()
            } catch {
                if (requestVersion === this.pastorContextRequestVersion) {
                    this.availabilityError =
                        'Der Abwesenheitsstatus der zuständigen Pfarrer:in konnte nicht geprüft werden.'
                }
            } finally {
                if (requestVersion === this.pastorContextRequestVersion) {
                    this.pastorContextLoading = false
                }
            }
        },
        /**
         * Lädt die Schnittmenge aus Diensthorizont und Verfügbarkeit nach Abwesenheit.
         *
         * @returns {Promise<void>} Abschluss der Kalenderabfrage.
         */
        async loadAfterDutyAvailability() {
            const requestVersion = ++this.afterDutyRequestVersion
            this.afterDutyDays = []
            this.afterDutyDirectContact = false
            const api = resolveApiClient(this.$api)
            const pastor = this.selectedPastor
            if (!pastor || !this.availabilityPool || !this.funeral.city) return
            try {
                const response = await api.get(
                    route('api.funeral-availability.after-duty', {
                        poolmaster: this.selectedPoolmasterId,
                        city: this.funeral.city,
                        pastor: pastor.id,
                    }),
                )
                if (requestVersion !== this.afterDutyRequestVersion) return
                this.afterDutyDays = response.data.days
                this.afterDutyDirectContact = response.data.direct_contact_required
            } catch {
                if (requestVersion === this.afterDutyRequestVersion) {
                    this.availabilityError =
                        'Die Beerdigungsverfügbarkeit nach der Abwesenheit konnte nicht geladen werden.'
                }
            }
        },
        /**
         * Übernimmt ein verfügbares Datum ohne eine Uhrzeit vorzugeben.
         *
         * @param {string} date ISO-Kalendertag.
         * @returns {void}
         */
        selectAvailabilityDate(date) {
            this.funeral.date = date
        },
        /**
         * Liefert das heutige Datum in der für Pfarrplaner maßgeblichen Zeitzone.
         *
         * @returns {string} Berliner ISO-Datum.
         */
        todayBerlinDate() {
            return new Intl.DateTimeFormat('sv-SE', {
                timeZone: 'Europe/Berlin',
                year: 'numeric',
                month: '2-digit',
                day: '2-digit',
            }).format(new Date())
        },
        /**
         * Übernimmt eine Person als Pfarrer:in.
         *
         * @param {FuneralPerson} user Ausgewählte Person.
         * @returns {void}
         */
        setPastor(user) {
            this.funeral.pastor = [user]
            this.funeral._poolmaster_assignment = {
                poolmaster_id: this.selectedPoolmasterId,
                assigned_user_id: Number(user.id),
            }
            this.manualOverrideWarning =
                user.available === false
                    ? 'Die ausgewählte Pfarrer:in ist für diesen Termin als nicht verfügbar markiert. Die manuelle Einteilung bleibt möglich.'
                    : ''
            this.pastorUpdated++
        },
    },
}
</script>

<style scoped>
.text-sm {
    font-size: 0.8em;
}
</style>
