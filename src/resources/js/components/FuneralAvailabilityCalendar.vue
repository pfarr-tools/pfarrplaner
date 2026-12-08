<template>
    <div class="funeral-availability-calendar">
        <div
            v-for="(week, weekIndex) in weeks"
            :key="week.start"
            class="table-responsive mb-3"
        >
            <table class="table table-sm table-bordered text-center align-middle">
                <caption class="caption-top fw-bold">
                    Woche
                    {{
                        weekIndex + 1
                    }}
                    ·
                    {{
                        formatDate(week.start)
                    }}–{{
                        formatDate(week.end)
                    }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">Zeitfenster</th>
                        <th
                            v-for="day in week.days"
                            :key="day.date"
                            scope="col"
                        >
                            {{ day.weekday }}<br />{{ day.dayOfMonth }}
                            <span
                                v-if="editable"
                                class="d-flex justify-content-center gap-1 mt-1"
                            >
                                <button
                                    type="button"
                                    class="btn btn-outline-success btn-sm day-action"
                                    :aria-label="`${day.weekday}, ${day.dayOfMonth}: ganzen Tag verfügbar`"
                                    @click="setDay(day.date, true)"
                                >
                                    <span
                                        class="mdi mdi-check-all"
                                        aria-hidden="true"
                                    />
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-danger btn-sm day-action"
                                    :aria-label="`${day.weekday}, ${day.dayOfMonth}: ganzen Tag nicht verfügbar`"
                                    @click="setDay(day.date, false)"
                                >
                                    <span
                                        class="mdi mdi-close"
                                        aria-hidden="true"
                                    />
                                </button>
                            </span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="period in periods"
                        :key="period.key"
                    >
                        <th scope="row">{{ period.label }}</th>
                        <td
                            v-for="day in week.days"
                            :key="day.date"
                        >
                            <button
                                type="button"
                                class="btn btn-sm availability-button"
                                :class="availabilityClass(day.date, period.key)"
                                :disabled="
                                    !editable && !isEffectivelyAvailable(day.date, period.key)
                                "
                                :aria-pressed="isManuallyAvailable(day.date, period.key)"
                                :aria-label="availabilityLabel(day, period, day.date)"
                                :title="availabilityLabel(day, period, day.date)"
                                @click="activate(day.date, period.key)"
                            >
                                <span
                                    class="mdi"
                                    :class="availabilityIcon(day.date, period.key)"
                                    aria-hidden="true"
                                />
                            </button>
                            <span
                                v-if="restrictionText(day.date)"
                                class="d-block text-muted small"
                                :title="restrictionText(day.date)"
                            >
                                <span
                                    class="mdi mdi-lock"
                                    aria-hidden="true"
                                />
                                <span class="visually-hidden">{{ restrictionText(day.date) }}</span>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div
            v-if="editable"
            class="d-flex flex-wrap gap-2"
            aria-label="Schnellaktionen für die Beerdigungsverfügbarkeit"
        >
            <button
                type="button"
                class="btn btn-outline-success btn-sm"
                aria-label="Alle Zeitfenster verfügbar setzen"
                @click="setAll(true)"
            >
                Alle verfügbar
            </button>
            <button
                type="button"
                class="btn btn-outline-danger btn-sm"
                @click="setAll(false)"
            >
                Alle nicht verfügbar
            </button>
            <div
                class="btn-group btn-group-sm"
                role="group"
                aria-label="Zeitfenster setzen"
            >
                <button
                    v-for="period in periods"
                    :key="period.key"
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="setPeriod(period.key, true)"
                >
                    {{ period.label }} verfügbar
                </button>
            </div>
            <div
                class="btn-group btn-group-sm"
                role="group"
                aria-label="Zeitfenster nicht verfügbar setzen"
            >
                <button
                    v-for="period in periods"
                    :key="`${period.key}-unavailable`"
                    type="button"
                    class="btn btn-outline-secondary"
                    @click="setPeriod(period.key, false)"
                >
                    {{ period.label }} nicht verfügbar
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import { formatPlannerDateForDisplay } from '../helpers/plannerDates'

/** @typedef {'morning'|'local_standard'|'afternoon'} AvailabilityPeriod */
/** @typedef {'absence'|'existing_service'|'manual_unavailability'} AvailabilityRestriction */

/** @type {Array<{key: AvailabilityPeriod, label: string}>} */
const PERIODS = [
    { key: 'morning', label: 'Vormittag' },
    { key: 'local_standard', label: 'Zur örtlich üblichen Zeit' },
    { key: 'afternoon', label: 'Nachmittag' },
]

/**
 * Gemeinsamer Kalender für manuelle und wirksame Beerdigungsverfügbarkeit.
 *
 * @typedef {{date: string, morning: boolean, local_standard: boolean, afternoon: boolean, reasons?: AvailabilityRestriction[]}} AvailabilityDay
 */
export default {
    name: 'FuneralAvailabilityCalendar',
    props: {
        modelValue: {
            /** @type {import('vue').PropType<AvailabilityDay[]>} */
            type: Array,
            required: true,
        },
        restrictions: {
            /** @type {import('vue').PropType<Record<string, AvailabilityRestriction[]>>} */
            type: Object,
            /** Erzeugt eine leere Einschränkungskarte.
             * @returns {Record<string, string[]>} Leere Einschränkungen.
             */
            default: () => ({}),
        },
        editable: {
            type: Boolean,
            default: false,
        },
    },
    emits: ['update:modelValue', 'select-date'],
    /**
     * Liefert die verfügbaren Zeitfenster für die Kalenderzeilen.
     *
     * @returns {{periods: typeof PERIODS}} Zeitfenster.
     */
    data() {
        return { periods: PERIODS }
    },
    computed: {
        /**
         * Gruppiert die Tage in Montag-bis-Samstag-Kalenderwochen.
         *
         * @returns {Array<{start: string, end: string, days: Array<{date: string, weekday: string, dayOfMonth: string}>}>} Kalenderwochen.
         */
        weeks() {
            /** @type {Map<string, Array<{date: string, weekday: string, dayOfMonth: string}>>} */
            const grouped = new Map()
            for (const entry of this.modelValue) {
                /** @type {Date} UTC date used to find the week start. */
                const date = new Date(`${entry.date}T00:00:00Z`)
                /** @type {number} Offset from the current weekday to Monday. */
                const mondayOffset = (date.getUTCDay() + 6) % 7
                date.setUTCDate(date.getUTCDate() - mondayOffset)
                const monday = date.toISOString().slice(0, 10)
                const days = grouped.get(monday) ?? []
                days.push({
                    date: entry.date,
                    weekday: formatPlannerDateForDisplay(entry.date, 'ccc'),
                    dayOfMonth: formatPlannerDateForDisplay(entry.date, 'd'),
                })
                grouped.set(monday, days)
            }

            return [...grouped.entries()].map(([start, days]) => {
                const end = new Date(`${start}T00:00:00Z`)
                end.setUTCDate(end.getUTCDate() + 6)
                return { start, end: end.toISOString().slice(0, 10), days }
            })
        },
    },
    methods: {
        /**
         * Formatiert ein Datum als deutsches Tagesdatum.
         *
         * @param {string} date ISO-Datum.
         * @returns {string} Deutsches Datum.
         */
        formatDate(date) {
            return formatPlannerDateForDisplay(date)
        },
        /**
         * Liefert den manuellen Wert eines Zeitfensters.
         *
         * @param {string} date ISO-Datum.
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @returns {boolean} Manueller Verfügbarkeitswert.
         */
        isManuallyAvailable(date, period) {
            return this.modelValue.find((entry) => entry.date === date)?.[period] ?? true
        },
        /**
         * Prüft die wirksame Verfügbarkeit einschließlich dynamischer Einschränkungen.
         *
         * @param {string} date ISO-Datum.
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @returns {boolean} Ob das Zeitfenster wirksam verfügbar ist.
         */
        isEffectivelyAvailable(date, period) {
            return this.isManuallyAvailable(date, period) && !this.restrictionText(date)
        },
        /**
         * Liefert den erklärenden Text für automatisch erkannte Konflikte.
         *
         * @param {string} date ISO-Datum.
         * @returns {string} Konflikterklärung.
         */
        restrictionText(date) {
            /** @type {Record<AvailabilityRestriction, string>} */
            const labels = {
                absence: 'An diesem Tag besteht bereits eine Abwesenheit.',
                existing_service: 'An diesem Tag ist bereits ein Gottesdienst eingetragen.',
                manual_unavailability: 'Für diesen Tag wurde manuell Nichtverfügbarkeit angegeben.',
            }
            return (this.restrictions[date] ?? [])
                .map((reason) => labels[reason] ?? reason)
                .join(' ')
        },
        /**
         * Erzeugt eine verständliche und zugängliche Beschriftung.
         *
         * @param {{date: string, weekday: string, dayOfMonth: string}} day Kalendertag.
         * @param {{key: AvailabilityPeriod, label: string}} period Zeitfenster.
         * @param {string} date ISO-Datum.
         * @returns {string} Beschriftung des Zeitfensters.
         */
        availabilityLabel(day, period, date) {
            const manual = this.isManuallyAvailable(date, period.key)
                ? 'manuell verfügbar'
                : 'manuell nicht verfügbar'
            return `${day.weekday}, ${day.dayOfMonth}. ${period.label}: ${manual}. ${this.restrictionText(date)}`.trim()
        },
        /**
         * Liefert die passende Statusdarstellung.
         *
         * @param {string} date ISO-Datum.
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @returns {string} Bootstrap-Klasse.
         */
        availabilityClass(date, period) {
            if (!this.isManuallyAvailable(date, period)) return 'btn-danger'
            if (this.restrictionText(date)) return 'btn-outline-secondary'
            return 'btn-success'
        },
        /**
         * Liefert ein Statussymbol für das Zeitfenster.
         *
         * @param {string} date ISO-Datum.
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @returns {string} Symbolklasse.
         */
        availabilityIcon(date, period) {
            if (this.restrictionText(date)) return 'mdi-lock'
            return this.isManuallyAvailable(date, period) ? 'mdi-check' : 'mdi-close'
        },
        /**
         * Schaltet einen Eintrag um oder übernimmt ein wirksames Datum.
         *
         * @param {string} date ISO-Datum.
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @returns {void}
         */
        activate(date, period) {
            if (!this.editable) {
                this.$emit('select-date', date)
                return
            }

            this.update((entry) => {
                if (entry.date === date) entry[period] = !entry[period]
            })
        },
        /**
         * Setzt alle Zeitfenster eines Tageswerts.
         *
         * @param {(entry: AvailabilityDay) => void} change Änderung.
         * @returns {void}
         */
        update(change) {
            const next = this.modelValue.map((entry) => ({ ...entry }))
            next.forEach(change)
            this.$emit('update:modelValue', next)
        },
        /**
         * Setzt alle Zeitfenster über alle Kalendertage.
         *
         * @param {boolean} available Zielwert.
         * @returns {void}
         */
        setAll(available) {
            this.update((entry) => PERIODS.forEach((period) => (entry[period.key] = available)))
        },
        /**
         * Setzt ein bestimmtes Zeitfenster über alle Kalendertage.
         *
         * @param {AvailabilityPeriod} period Zeitfensterkennung.
         * @param {boolean} available Zielwert.
         * @returns {void}
         */
        setPeriod(period, available) {
            this.update((entry) => (entry[period] = available))
        },
        /**
         * Setzt alle Zeitfenster eines Tages.
         *
         * @param {string} date ISO-Datum.
         * @param {boolean} available Zielwert.
         * @returns {void}
         */
        setDay(date, available) {
            this.update((entry) => {
                if (entry.date === date) {
                    PERIODS.forEach((period) => (entry[period.key] = available))
                }
            })
        },
    },
}
</script>

<style scoped>
.availability-button {
    min-width: 2.25rem;
    min-height: 2.25rem;
}

.day-action {
    padding: 0.1rem 0.35rem;
}
</style>
