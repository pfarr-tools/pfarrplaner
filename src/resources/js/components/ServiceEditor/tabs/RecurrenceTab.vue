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
    <div class="recurrence-tab">
        <FormCheck
            v-model="recurring"
            class="mb-2"
            label="Diese Veranstaltung wird regelmäßig wiederholt."
        />
        <div
            v-if="recurring"
            :key="myService.rrule"
        >
            <hr />
            <div class="row">
                <div class="col-md-4">
                    <FormGroup
                        class="form-inline"
                        label="Wiederholen alle"
                    >
                        <div class="input-group">
                            <input
                                id="recurrenceIntervalInput"
                                v-model="recurrOptions.interval"
                                type="number"
                                class="form-control"
                                aria-label="Intervall"
                                min="1"
                            />
                            <div class="input-group-text p-0">
                                <button
                                    class="btn btn-outline-secondary dropdown-toggle"
                                    type="button"
                                    data-toggle="dropdown"
                                    aria-haspopup="true"
                                    :aria-expanded="freqDropdown ? 'true' : 'false'"
                                    @click="freqDropdown = !freqDropdown"
                                >
                                    {{ freqText }}
                                </button>
                                <div
                                    class="dropdown-menu"
                                    :class="{ show: freqDropdown }"
                                >
                                    <button
                                        type="button"
                                        class="dropdown-item"
                                        @click="selectFrequency('DAILY')"
                                    >
                                        Tage
                                    </button>
                                    <button
                                        type="button"
                                        class="dropdown-item"
                                        @click="selectFrequency('WEEKLY')"
                                    >
                                        Wochen
                                    </button>
                                    <button
                                        type="button"
                                        class="dropdown-item"
                                        @click="selectFrequency('MONTHLY')"
                                    >
                                        Monate
                                    </button>
                                    <button
                                        type="button"
                                        class="dropdown-item"
                                        @click="selectFrequency('YEARLY')"
                                    >
                                        Jahre
                                    </button>
                                </div>
                            </div>
                        </div>
                    </FormGroup>
                </div>
                <div
                    v-if="recurrOptions.freq == 'WEEKLY'"
                    class="col-md-4"
                >
                    <FormGroup label="An folgenden Wochentagen">
                        <div class="d-flex flex-wrap gap-3">
                            <div
                                v-for="(dayName, dayKey) in {
                                    MO: 'Mo',
                                    TU: 'Di',
                                    WE: 'Mi',
                                    TH: 'Do',
                                    FR: 'Fr',
                                    SA: 'Sa',
                                    SU: 'So',
                                }"
                                :key="dayKey"
                                class="form-check"
                            >
                                <input
                                    :id="`recurrence-${dayKey}`"
                                    type="checkbox"
                                    class="form-check-input"
                                    :checked="recurrOptions.byday.includes(dayKey)"
                                    @input="setWeekDayFromInput($event, dayKey)"
                                />
                                <label
                                    class="form-check-label ms-1"
                                    :for="`recurrence-${dayKey}`"
                                    >{{ dayName }}</label
                                >
                            </div>
                        </div>
                    </FormGroup>
                </div>
                <div
                    v-if="recurrOptions.freq == 'MONTHLY'"
                    class="col-md-8"
                >
                    <label class="form-label">Im Monat wiederholen:</label>
                    <div class="row mb-2">
                        <div class="col-1">
                            <input
                                id="monthModeDayNo"
                                v-model="recurrOptions.monthMode"
                                type="radio"
                                class="form-check-input"
                                value="dayNo"
                            />
                            <label for="monthModeDayNo">am:</label>
                        </div>
                        <div class="col-3">
                            <input
                                id="recurrenceMonthDayInput"
                                v-model="recurrOptions.bymonthday"
                                class="form-control"
                                type="number"
                                aria-label="Tag im Monat"
                                :disabled="recurrOptions.monthMode != 'dayNo'"
                            />
                        </div>
                        <div class="col-1">&nbsp;Tag</div>
                    </div>
                    <div class="row">
                        <div class="col-1">
                            <input
                                id="monthModeRule"
                                v-model="recurrOptions.monthMode"
                                type="radio"
                                class="form-check-input"
                                value="rule"
                            />
                            <label for="monthModeRule">am:</label>
                        </div>
                        <div class="col-4">
                            <select
                                id="recurrenceBySetPosInput"
                                v-model="recurrOptions.bysetpos"
                                class="form-control"
                                aria-label="Position im Monat"
                                :disabled="recurrOptions.monthMode != 'rule'"
                            >
                                <option value="1">ersten</option>
                                <option value="2">zweiten</option>
                                <option value="3">dritten</option>
                                <option value="4">vierten</option>
                                <option value="5">fünften</option>
                                <option value="-3">drittletzten</option>
                                <option value="-2">vorletzten</option>
                                <option value="-1">letzten</option>
                            </select>
                        </div>
                        <div class="col-4">
                            <select
                                id="recurrenceByDayInput"
                                v-model="recurrOptions.byday"
                                class="form-control"
                                aria-label="Wochentag im Monat"
                                :disabled="recurrOptions.monthMode != 'rule'"
                            >
                                <option value="MO">Montag</option>
                                <option value="TU">Dienstag</option>
                                <option value="WE">Mittwoch</option>
                                <option value="TH">Donnerstag</option>
                                <option value="FR">Freitag</option>
                                <option value="SA">Samstag</option>
                                <option value="SU">Sonntag</option>
                                <option value="MO,TU,WE,TH,FR">Wochentag</option>
                                <option value="SA,SU">Wochenendtag</option>
                            </select>
                        </div>
                    </div>
                    <div class="row" />
                </div>
            </div>
            <hr />
            <div class="row mt-2">
                <div class="col-md-6">
                    <FormCheck
                        v-model="myService.exclude_school_holidays"
                        label="Nicht in den Schulferien"
                    />
                </div>
                <div class="col-md-6">
                    <FormCheck
                        v-model="myService.exclude_public_holidays"
                        label="Nicht an gesetzlichen Feiertagen"
                    />
                </div>
            </div>
            <FormGroup
                v-if="myService.exclude_school_holidays || myService.exclude_public_holidays"
                class="mt-2"
                label="Bundesland für Ferien- und Feiertagsregeln"
            >
                <select
                    v-model="myService.school_holiday_state"
                    class="form-select"
                >
                    <option :value="null">Standard aus der Kalenderkonfiguration</option>
                    <option
                        v-for="state in holidayStates"
                        :key="state.value"
                        :value="state.value"
                    >
                        {{ state.label }}
                    </option>
                </select>
            </FormGroup>
            <div class="mt-2 d-flex align-items-center gap-2">
                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="previewLoading"
                    @click="requestPreview"
                >
                    {{ previewLoading ? 'Vorschau wird geladen …' : 'Vorschau prüfen' }}
                </button>
                <span
                    v-if="previewCount !== null"
                    class="small text-muted"
                >
                    {{ previewCount }}
                    {{ previewCount === 1 ? 'Termin' : 'Termine' }} in der Vorschau
                </span>
            </div>
            <div
                v-if="previewWarnings.length"
                class="alert alert-warning small mt-2"
                role="alert"
            >
                <div
                    v-for="(warning, index) in previewWarnings"
                    :key="index"
                >
                    {{ warning }}
                </div>
            </div>
            <hr />
            <fieldset class="mt-2">
                <legend class="h6">Individuelle Ausnahmen</legend>
                <ul
                    v-if="recurrenceExceptions.length"
                    class="list-group list-group-flush small mb-2"
                >
                    <li
                        v-for="exception in recurrenceExceptions"
                        :key="exception.id"
                        class="list-group-item d-flex justify-content-between align-items-center px-0"
                    >
                        <span>{{ exceptionLabel(exception) }}</span>
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-danger"
                            aria-label="Ausnahme entfernen"
                            @click="deleteException(exception)"
                        >
                            Entfernen
                        </button>
                    </li>
                </ul>
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small">Art</label>
                        <select
                            v-model="exceptionForm.kind"
                            class="form-select form-select-sm"
                        >
                            <option value="add">Zusatztermin</option>
                            <option value="cancel">Absage</option>
                            <option value="move">Verschiebung</option>
                            <option value="override">Überschreibung</option>
                        </select>
                    </div>
                    <div
                        v-if="exceptionForm.kind !== 'add'"
                        class="col-md-3"
                    >
                        <label class="form-label small">Ursprünglicher Termin</label>
                        <input
                            v-model="exceptionForm.original_starts_at"
                            type="datetime-local"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div
                        v-if="exceptionForm.kind === 'add' || exceptionForm.kind === 'move'"
                        class="col-md-3"
                    >
                        <label class="form-label small">Neuer Beginn</label>
                        <input
                            v-model="exceptionForm.starts_at"
                            type="datetime-local"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div
                        v-if="exceptionForm.kind === 'add' || exceptionForm.kind === 'move'"
                        class="col-md-3"
                    >
                        <label class="form-label small">Neues Ende</label>
                        <input
                            v-model="exceptionForm.ends_at"
                            type="datetime-local"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div
                        v-if="exceptionForm.kind === 'override'"
                        class="col-md-3"
                    >
                        <label class="form-label small">Neuer Titel</label>
                        <input
                            v-model="exceptionForm.override_title"
                            type="text"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small">Notiz</label>
                        <input
                            v-model="exceptionForm.note"
                            type="text"
                            class="form-control form-control-sm"
                        />
                    </div>
                    <div class="col-md-3">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-primary"
                            :disabled="exceptionSaving"
                            @click="saveException"
                        >
                            Ausnahme speichern
                        </button>
                    </div>
                </div>
            </fieldset>
            <div class="row mt-2">
                <div class="col-md-7">
                    <label>Wiederholen bis:</label>
                    <div class="row">
                        <div class="col-6">
                            <input
                                v-model="recurrOptions.repeatMode"
                                type="radio"
                                class="form-check-input"
                                name="repeat_until"
                                value="always"
                            />
                            <label>Ohne Ende</label>
                        </div>
                        <div class="col-6" />
                    </div>
                    <div class="row">
                        <div class="col-6">
                            <input
                                v-model="recurrOptions.repeatMode"
                                type="radio"
                                class="form-check-input"
                                name="repeat_until"
                                value="until"
                            />
                            <label>Datum</label>
                        </div>
                        <div class="col-6">
                            <FormDatePicker
                                v-model="recurrOptions.until"
                                iso-date
                                :disabled="recurrOptions.repeatMode != 'until'"
                            />
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6">
                            <input
                                v-model="recurrOptions.repeatMode"
                                type="radio"
                                class="form-check-input"
                                name="repeat_until"
                                value="count"
                            />
                            <label>Anzahl Termine</label>
                        </div>
                        <div class="col-6">
                            <FormInput
                                v-model="recurrOptions.count"
                                type="number"
                                :disabled="recurrOptions.repeatMode != 'count'"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import FormGroup from '../../Ui/forms/FormGroup.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormDatePicker from '../../Ui/forms/FormDatePicker.vue'
import FormInput from '../../Ui/forms/FormInput.vue'

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * @typedef {(service: import('../types').RecurrentService) => import('../types').RecurrenceOptions} RecurrenceParser
 */

export default {
    name: 'RecurrenceTab',
    components: { FormInput, FormDatePicker, FormCheck, FormGroup },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        const myService = /** @type {import('../types').RecurrentService} */ (
            /** @type {unknown} */ (this.service)
        )
        myService.rrule = myService.rrule || ''
        myService.exclude_school_holidays = Boolean(myService.exclude_school_holidays)
        myService.exclude_public_holidays = Boolean(myService.exclude_public_holidays)
        myService.school_holiday_state = myService.school_holiday_state || null
        const recurring = myService.rrule !== ''
        const parse = /** @type {RecurrenceParser} */ (this['parse'])

        return {
            myService,
            recurring,
            recurrOptions: parse(myService),
            freqDropdown: false,
            previewLoading: false,
            previewCount: /** @type {number | null} */ (null),
            previewWarnings: /** @type {string[]} */ ([]),
            recurrenceExceptions:
                /** @type {Array<{id: number|string, kind: string, original_starts_at?: string|null, starts_at?: string|null, note?: string|null, overrides?: Record<string, unknown>}>} */ ([]),
            exceptionSaving: false,
            exceptionForm: {
                kind: 'add',
                original_starts_at: '',
                starts_at: '',
                ends_at: '',
                override_title: '',
                note: '',
            },
        }
    },
    computed: {
        /**
         * Liefert die auswählbaren Bundesländer für Ferien- und Feiertagsregeln.
         *
         * @returns {Array<{value: string, label: string}>} Bundeslandoptionen.
         */
        holidayStates() {
            return [
                { value: 'BW', label: 'Baden-Württemberg' },
                { value: 'BY', label: 'Bayern' },
                { value: 'BE', label: 'Berlin' },
                { value: 'BB', label: 'Brandenburg' },
                { value: 'HB', label: 'Bremen' },
                { value: 'HH', label: 'Hamburg' },
                { value: 'HE', label: 'Hessen' },
                { value: 'MV', label: 'Mecklenburg-Vorpommern' },
                { value: 'NI', label: 'Niedersachsen' },
                { value: 'NW', label: 'Nordrhein-Westfalen' },
                { value: 'RP', label: 'Rheinland-Pfalz' },
                { value: 'SL', label: 'Saarland' },
                { value: 'SN', label: 'Sachsen' },
                { value: 'ST', label: 'Sachsen-Anhalt' },
                { value: 'SH', label: 'Schleswig-Holstein' },
                { value: 'TH', label: 'Thüringen' },
            ]
        },
        freqText() {
            switch (this.recurrOptions.freq) {
                case 'DAILY':
                    return 'Tage'
                case 'WEEKLY':
                    return 'Wochen'
                case 'MONTHLY':
                    return 'Monate'
                case 'YEARLY':
                    return 'Jahre'
            }
            return ''
        },
        RRule() {
            if (!this.recurring) return ''
            /** @type {Record<string, string | number | null>} */
            const rruleConditions = {
                FREQ: this.recurrOptions.freq,
                INTERVAL: this.recurrOptions.interval,
            }

            switch (this.recurrOptions.freq) {
                case 'WEEKLY':
                    if (this.recurrOptions.byday)
                        rruleConditions['BYDAY'] = this.recurrOptions.byday
                    break
                case 'MONTHLY':
                    switch (this.recurrOptions.monthMode) {
                        case 'dayNo':
                            rruleConditions['BYMONTHDAY'] = this.recurrOptions.bymonthday
                            break
                        case 'rule':
                            rruleConditions['BYSETPOS'] = this.recurrOptions.bysetpos
                            if (this.recurrOptions.byday)
                                rruleConditions['BYDAY'] = this.recurrOptions.byday
                            break
                    }
                    break
            }

            switch (this.recurrOptions.repeatMode) {
                case 'until':
                    delete rruleConditions['COUNT']
                    rruleConditions['UNTIL'] = this.recurrOptions.until
                    break
                case 'count':
                    delete rruleConditions['UNTIL']
                    rruleConditions['COUNT'] = this.recurrOptions.count
                    break
                case 'always':
                    delete rruleConditions['COUNT']
                    delete rruleConditions['UNTIL']
            }

            const rrule = []
            for (const key in rruleConditions) {
                rrule.push(key + '=' + rruleConditions[key])
            }

            return 'RRULE:' + rrule.join(';')
        },
    },
    watch: {
        recurring(newVal, _oldVal) {
            if (newVal) {
                this.recurrOptions = this.setDefaults(this.myService)
            }
        },
        'recurrOptions.freq': function (newVal, _oldVal) {
            switch (newVal) {
                case 'WEEKLY':
                case 'MONTHLY':
                    if (!this.recurrOptions.byday)
                        this.recurrOptions.byday =
                            ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'][
                                moment(this.myService.date).day()
                            ] ?? ''
                    break
            }
        },
        RRule(newVal, _oldVal) {
            this.myService.rrule = newVal
        },
    },
    created() {
        const serviceId = this.myService.id
        if (typeof serviceId === 'number' || typeof serviceId === 'string') {
            this.loadExceptions(serviceId)
        }
    },
    methods: {
        /**
         * Lädt die gespeicherten Serienausnahmen.
         *
         * @param {number|string} serviceId Gottesdienst-ID.
         * @returns {Promise<void>}
         */
        async loadExceptions(serviceId) {
            try {
                const api = /** @type {() => import('axios').AxiosInstance} */ (
                    /** @type {unknown} */ (this.$api)
                )
                const response = await api().get(
                    route('api.service.recurrence-exceptions.index', { service: serviceId }),
                )
                const payload = /** @type {{ data?: unknown }} */ (response.data || {})
                this.recurrenceExceptions = Array.isArray(payload.data)
                    ? /** @type {typeof this.recurrenceExceptions} */ (payload.data)
                    : []
            } catch {
                this.recurrenceExceptions = []
            }
        },
        /**
         * Speichert eine neue Ausnahme und lädt die Liste neu.
         *
         * @returns {Promise<void>}
         */
        async saveException() {
            const serviceId = this.myService.id
            if (typeof serviceId !== 'number' && typeof serviceId !== 'string') return
            const form = this.exceptionForm
            /** @type {Record<string, unknown>} */
            const payload = {
                kind: form.kind,
                note: form.note || null,
            }
            if (form.kind !== 'add' && form.original_starts_at) {
                payload['original_starts_at'] = new Date(form.original_starts_at).toISOString()
            }
            if ((form.kind === 'add' || form.kind === 'move') && form.starts_at) {
                payload['starts_at'] = new Date(form.starts_at).toISOString()
            }
            if ((form.kind === 'add' || form.kind === 'move') && form.ends_at) {
                payload['ends_at'] = new Date(form.ends_at).toISOString()
            }
            if (form.kind === 'override') {
                payload['overrides'] = form.override_title ? { title: form.override_title } : {}
            }
            this.exceptionSaving = true
            try {
                const api = /** @type {() => import('axios').AxiosInstance} */ (
                    /** @type {unknown} */ (this.$api)
                )
                await api().post(
                    route('api.service.recurrence-exceptions.store', { service: serviceId }),
                    payload,
                )
                this.exceptionForm = {
                    kind: 'add',
                    original_starts_at: '',
                    starts_at: '',
                    ends_at: '',
                    override_title: '',
                    note: '',
                }
                await this.loadExceptions(serviceId)
            } finally {
                this.exceptionSaving = false
            }
        },
        /**
         * Entfernt eine gespeicherte Ausnahme.
         *
         * @param {{id: number|string}} exception Ausnahme.
         * @returns {Promise<void>}
         */
        async deleteException(exception) {
            const serviceId = this.myService.id
            if (typeof serviceId !== 'number' && typeof serviceId !== 'string') return
            try {
                const api = /** @type {() => import('axios').AxiosInstance} */ (
                    /** @type {unknown} */ (this.$api)
                )
                await api().delete(
                    route('api.service.recurrence-exceptions.destroy', {
                        service: serviceId,
                        exception: exception.id,
                    }),
                )
                await this.loadExceptions(serviceId)
            } catch {
                // Die Liste bleibt beim Fehler unverändert.
            }
        },
        /**
         * Liefert eine lesbare Beschriftung einer Ausnahme.
         *
         * @param {{kind: string, original_starts_at?: string|null, starts_at?: string|null, note?: string|null}} exception Ausnahme.
         * @returns {string} Beschriftung.
         */
        exceptionLabel(exception) {
            const labels = /** @type {Record<string, string>} */ ({
                add: 'Zusatztermin',
                cancel: 'Absage',
                move: 'Verschiebung',
                override: 'Überschreibung',
            })
            const kind = labels[exception.kind] ?? exception.kind
            const date = exception.starts_at || exception.original_starts_at
            const formatted = date ? new Date(date).toLocaleString('de-DE') : ''
            return [kind, formatted, exception.note].filter(Boolean).join(' · ')
        },
        /**
         * Fragt eine unverbindliche Serienvorschau inklusive Abdeckungswarnungen ab.
         *
         * @returns {Promise<void>}
         */
        async requestPreview() {
            const serviceId = this.myService.id
            if (typeof serviceId !== 'number' && typeof serviceId !== 'string') return
            this.previewLoading = true
            this.previewWarnings = []
            try {
                const api = /** @type {() => import('axios').AxiosInstance} */ (
                    /** @type {unknown} */ (this.$api)
                )
                const response = await api().post(
                    route('api.service.recurrence.preview', { service: serviceId }),
                    {
                        rrule: this.myService.rrule,
                        exclude_school_holidays: this.myService.exclude_school_holidays,
                        exclude_public_holidays: this.myService.exclude_public_holidays,
                        school_holiday_state: this.myService.school_holiday_state,
                        date: this.myService.date,
                    },
                )
                const payload = /** @type {{ occurrences?: unknown, warnings?: unknown }} */ (
                    response.data || {}
                )
                this.previewCount = Array.isArray(payload.occurrences)
                    ? payload.occurrences.length
                    : 0
                this.previewWarnings = Array.isArray(payload.warnings)
                    ? payload.warnings.filter((item) => typeof item === 'string')
                    : []
            } catch {
                this.previewCount = null
                this.previewWarnings = ['Die Vorschau konnte nicht geladen werden.']
            } finally {
                this.previewLoading = false
            }
        },
        /**
         * Select a recurrence frequency and close its dropdown.
         *
         * @param {string} frequency RRule frequency to select.
         */
        selectFrequency(frequency) {
            this.recurrOptions.freq = frequency
            this.freqDropdown = false
        },
        /**
         * Build the default recurrence options for a service.
         *
         * @param {import('../types').RecurrentService} service Service being edited.
         * @returns {import('../types').RecurrenceOptions} Default options.
         */
        setDefaults(service) {
            return {
                freq: 'WEEKLY',
                until: moment(service.date).add(1, 'year').toISOString(),
                count: 12,
                interval: 1,
                byday: ['SU', 'MO', 'TU', 'WE', 'TH', 'FR', 'SA'][moment(service.date).day()] ?? '',
                byyearday: null,
                bymonth: null,
                bymonthday: moment(service.date).date(),
                bysetpos: 1,
                repeatMode: 'always',
                monthMode: 'dayNo',
            }
        },
        /**
         * Parse the stored RRULE into the options used by the form.
         *
         * @param {import('../types').RecurrentService} service Service being edited.
         * @returns {import('../types').RecurrenceOptions} Parsed options.
         */
        parse(service) {
            if (service.rrule === '') return this.setDefaults(service)
            /** @type {Record<string, string>} */
            const parsed = {}
            const parts = service.rrule.replace('RRULE:', '').split(';')
            for (const key in parts) {
                /** @type {string[]} Schlüssel-Wert-Paar der RRULE. */
                const pSet = (parts[key] ?? '').split('=')
                parsed[(pSet[0] ?? '').toLowerCase()] = pSet[1] ?? ''
            }
            if (parsed['count']) parsed['repeatMode'] = 'count'
            if (parsed['until']) parsed['repeatMode'] = 'until'

            return {
                ...this.setDefaults(service),
                ...parsed,
            }
        },
        /**
         * Add or remove a weekday from the weekly repetition rule.
         *
         * @param {InputEvent} e Checkbox input event.
         * @param {string} wkDay Two-letter weekday code.
         */
        setWeekDayFromInput(e, wkDay) {
            const target = /** @type {HTMLInputElement} */ (e.target)
            /** @type {string} */
            let byday = this.recurrOptions.byday || ''
            if (byday) {
                byday = byday
                    .split(',')
                    .filter((day) => day !== wkDay)
                    .join(',')
            }
            if (target.checked) {
                /** @type {string[]} */
                const days = byday.split(',').filter((day) => day !== '')
                days.push(wkDay)
                byday = days.join(',')
            }
            this.recurrOptions.byday = byday
        },
    },
}
</script>

<style scoped></style>
