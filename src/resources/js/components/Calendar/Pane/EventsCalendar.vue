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
    <div class="events-month">
        <div
            v-if="loading"
            class="events-grid-wrapper events-loading"
        >
            <div class="events-grid-frame">
                <div class="events-weekdays">
                    <div class="week-header" />
                    <div
                        v-for="weekday in weekdayLabels"
                        :key="'loading_' + weekday"
                        class="weekday-header"
                    >
                        {{ weekday }}
                    </div>
                </div>
                <div class="events-weeks">
                    <div
                        v-for="week in 6"
                        :key="'loading_week_' + week"
                        class="events-week-row"
                    >
                        <div class="week-number-cell skeleton-week-number" />
                        <div
                            v-for="day in 7"
                            :key="'loading_day_' + week + '_' + day"
                            class="day-cell"
                        >
                            <div class="day-shell">
                                <div class="skeleton-day-number" />
                                <div
                                    v-for="eventIndex in 3"
                                    :key="'skeleton_event_' + week + '_' + day + '_' + eventIndex"
                                    class="skeleton-event"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div
            v-else
            class="events-grid-wrapper"
        >
            <div class="events-grid-frame">
                <div class="events-weekdays">
                    <div class="week-header">KW</div>
                    <div
                        v-for="weekday in weekdayLabels"
                        :key="weekday"
                        class="weekday-header"
                    >
                        {{ weekday }}
                    </div>
                </div>
                <div class="events-weeks">
                    <div
                        v-for="week in weeks"
                        :key="'week_' + week.weekNumber + '_' + week.days[0]?.key"
                        class="events-week-row"
                    >
                        <div class="week-number-cell">
                            {{ week.weekNumber }}
                        </div>
                        <div class="week-content">
                            <div class="week-day-headers">
                                <div
                                    v-for="day in week.days"
                                    :key="'header_' + day.key"
                                    class="day-header-cell"
                                    :class="dayCellClasses(day)"
                                    title="Klicken, um hier eine neue Veranstaltung anzulegen"
                                    @click="openCreateModal(day.key)"
                                >
                                    <div class="day-header">
                                        <span class="day-number">{{ day.label }}</span>
                                        <span
                                            v-if="isToday(day.date)"
                                            class="badge text-bg-primary"
                                            >Heute</span
                                        >
                                    </div>
                                </div>
                            </div>
                            <div
                                v-if="weekSpanRows(week).length"
                                class="week-span-rows"
                            >
                                <div
                                    v-for="(spanRow, rowIndex) in weekSpanRows(week)"
                                    :key="'span_row_' + week.weekNumber + '_' + rowIndex"
                                    class="week-span-row"
                                >
                                    <button
                                        v-for="event in spanRow"
                                        :key="event.segmentKey"
                                        type="button"
                                        class="event-card event-span-card"
                                        :class="eventCardClasses(event)"
                                        :style="eventSpanStyle(event)"
                                        :title="eventTooltip(event)"
                                        @click.stop
                                    >
                                        <span class="event-headline">
                                            <span class="event-time">{{
                                                eventTimeLabel(event)
                                            }}</span>
                                            <span class="event-title">{{ event.title }}</span>
                                        </span>
                                        <span class="event-location">{{
                                            eventLocationLabel(event)
                                        }}</span>
                                        <div class="event-overlay">
                                            <div class="event-overlay-buttons">
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        !event.raw?.isRecurring
                                                    "
                                                    type="button"
                                                    class="btn btn-primary btn-sm"
                                                    title="Veranstaltung bearbeiten"
                                                    @click.stop="editEvent(event)"
                                                >
                                                    <span class="mdi mdi-pencil" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        event.raw?.['event_class'] == 'service'
                                                    "
                                                    type="button"
                                                    class="btn btn-light btn-sm"
                                                    title="Liturgie bearbeiten"
                                                    @click.stop="
                                                        $inertia.get(
                                                            route(
                                                                'liturgy.editor',
                                                                event.raw?.event_slug
                                                                    ? [event.raw.event_slug]
                                                                    : undefined,
                                                            ),
                                                        )
                                                    "
                                                >
                                                    <span class="mdi mdi-view-list" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        event.raw?.['event_class'] == 'service'
                                                    "
                                                    type="button"
                                                    class="btn btn-light btn-sm"
                                                    title="Predigt bearbeiten"
                                                    @click.stop="
                                                        $inertia.get(
                                                            route(
                                                                'service.sermon.editor',
                                                                event.raw?.event_slug
                                                                    ? [event.raw.event_slug]
                                                                    : undefined,
                                                            ),
                                                        )
                                                    "
                                                >
                                                    <span class="mdi mdi-microphone" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        event.raw?.isRecurring
                                                    "
                                                    type="button"
                                                    class="btn btn-primary btn-sm"
                                                    title="Serie bearbeiten"
                                                    @click.stop="editEvent(event)"
                                                >
                                                    <span class="mdi mdi-pencil" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        event.raw?.isRecurring
                                                    "
                                                    type="button"
                                                    class="btn btn-light btn-sm"
                                                    title="Einzeltermin bearbeiten"
                                                    @click.stop="editOccurence(event)"
                                                >
                                                    <span class="mdi mdi-calendar-edit" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        event.raw?.isRecurring
                                                    "
                                                    type="button"
                                                    class="btn btn-danger btn-sm"
                                                    title="Einzeltermin löschen"
                                                    @click.stop="deleteOccurence(event)"
                                                >
                                                    <span class="mdi mdi-delete" />
                                                </button>
                                                <button
                                                    v-if="
                                                        event.isReadOnly !== true &&
                                                        !event.raw?.isRecurring
                                                    "
                                                    type="button"
                                                    class="btn btn-danger btn-sm"
                                                    title="Veranstaltung löschen"
                                                    @click.stop="deleteEvent(event)"
                                                >
                                                    <span class="mdi mdi-delete" />
                                                </button>
                                            </div>
                                        </div>
                                    </button>
                                </div>
                            </div>
                            <div class="week-days-grid">
                                <div
                                    v-for="day in week.days"
                                    :key="day.key"
                                    class="day-cell"
                                    :class="dayCellClasses(day)"
                                    title="Klicken, um hier eine neue Veranstaltung anzulegen"
                                    @click="openCreateModal(day.key)"
                                >
                                    <div class="day-shell">
                                        <div class="day-events">
                                            <button
                                                v-for="event in visibleEvents(day.key)"
                                                :key="event.segmentKey"
                                                type="button"
                                                class="event-card"
                                                :class="eventCardClasses(event)"
                                                :style="eventStyle(event)"
                                                :title="eventTooltip(event)"
                                                @click.stop
                                            >
                                                <span class="event-headline">
                                                    <span class="event-time">{{
                                                        eventTimeLabel(event)
                                                    }}</span>
                                                    <span class="event-title">{{
                                                        event.title
                                                    }}</span>
                                                </span>
                                                <span class="event-location">{{
                                                    eventLocationLabel(event)
                                                }}</span>
                                                <div class="event-overlay">
                                                    <div class="event-overlay-buttons">
                                                        <button
                                                            v-if="
                                                                event.isReadOnly !== true &&
                                                                !event.raw?.isRecurring
                                                            "
                                                            type="button"
                                                            class="btn btn-primary btn-sm"
                                                            title="Veranstaltung bearbeiten"
                                                            @click.stop="editEvent(event)"
                                                        >
                                                            <span class="mdi mdi-pencil" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.raw?.['event_class'] ==
                                                                'service'
                                                            "
                                                            type="button"
                                                            class="btn btn-light btn-sm"
                                                            title="Liturgie bearbeiten"
                                                            @click.stop="
                                                                $inertia.get(
                                                                    route(
                                                                        'liturgy.editor',
                                                                        event.raw?.event_slug
                                                                            ? [event.raw.event_slug]
                                                                            : undefined,
                                                                    ),
                                                                )
                                                            "
                                                        >
                                                            <span class="mdi mdi-view-list" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.raw?.['event_class'] ==
                                                                'service'
                                                            "
                                                            type="button"
                                                            class="btn btn-light btn-sm"
                                                            title="Predigt bearbeiten"
                                                            @click.stop="
                                                                $inertia.get(
                                                                    route(
                                                                        'service.sermon.editor',
                                                                        event.raw?.event_slug
                                                                            ? [event.raw.event_slug]
                                                                            : undefined,
                                                                    ),
                                                                )
                                                            "
                                                        >
                                                            <span class="mdi mdi-microphone" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.isReadOnly !== true &&
                                                                event.raw?.isRecurring
                                                            "
                                                            type="button"
                                                            class="btn btn-primary btn-sm"
                                                            title="Serie bearbeiten"
                                                            @click.stop="editEvent(event)"
                                                        >
                                                            <span class="mdi mdi-pencil" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.isReadOnly !== true &&
                                                                event.raw?.isRecurring
                                                            "
                                                            type="button"
                                                            class="btn btn-light btn-sm"
                                                            title="Einzeltermin bearbeiten"
                                                            @click.stop="editOccurence(event)"
                                                        >
                                                            <span class="mdi mdi-calendar-edit" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.isReadOnly !== true &&
                                                                event.raw?.isRecurring
                                                            "
                                                            type="button"
                                                            class="btn btn-danger btn-sm"
                                                            title="Einzeltermin löschen"
                                                            @click.stop="deleteOccurence(event)"
                                                        >
                                                            <span class="mdi mdi-delete" />
                                                        </button>
                                                        <button
                                                            v-if="
                                                                event.isReadOnly !== true &&
                                                                !event.raw?.isRecurring
                                                            "
                                                            type="button"
                                                            class="btn btn-danger btn-sm"
                                                            title="Veranstaltung löschen"
                                                            @click.stop="deleteEvent(event)"
                                                        >
                                                            <span class="mdi mdi-delete" />
                                                        </button>
                                                    </div>
                                                </div>
                                            </button>
                                        </div>
                                        <div
                                            v-if="dayHasNoEvents(day.key)"
                                            class="day-create-hint"
                                        >
                                            <span class="mdi mdi-plus-circle-outline" />
                                            Klicken zum Anlegen
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <Modal
            v-if="createModalVisible"
            title="Veranstaltung anlegen"
            :allow-close="false"
            max-width="26rem"
            @cancel="closeCreateModal"
        >
            <div class="mb-3">
                {{ createModalDateLabel }}
            </div>
            <div class="create-city-buttons">
                <button
                    v-for="city in createCityOptions"
                    :key="city.id"
                    type="button"
                    class="btn btn-outline-primary text-start"
                    @click="createEventAtDay(city.id)"
                >
                    {{ city.name }}
                </button>
            </div>
        </Modal>
    </div>
</template>

<script>
import dayjs from 'dayjs'
import isoWeek from 'dayjs/plugin/isoWeek'
import localizedFormat from 'dayjs/plugin/localizedFormat'
import 'dayjs/locale/de'
import Modal from '../../Ui/modals/Modal.vue'

dayjs.extend(isoWeek)
dayjs.extend(localizedFormat)
dayjs.locale('de')

export default {
    name: 'EventsCalendar',
    components: {
        Modal,
    },
    props: {
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        calendar: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarId[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste beschreibbarer Städte.
             */
            default: () => [],
        },
        writableCities: {
            /** @type {import('vue').PropType<import('../calendarTypes').CalendarCity[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Kalenderliste.
             */
            default: () => [],
        },
    },
    data() {
        return {
            loading: false,
            /** @type {import('../calendarTypes').CalendarEvent[]} */
            events: [],
            createModalVisible: false,
            /** @type {string | null} */
            selectedCreateDay: null,
        }
    },
    computed: {
        monthDate() {
            return dayjs(this.date + '-01').locale('de')
        },
        calendarFilter() {
            return this.calendar.filter(Boolean).join(',')
        },
        createCityOptions() {
            return this.writableCities
                .filter((city) => !city.is_org)
                .map((city) => ({ id: city.id, name: city.name }))
        },
        createModalDateLabel() {
            if (!this.selectedCreateDay) return ''
            return dayjs(this.selectedCreateDay).locale('de').format('dddd, DD. MMMM YYYY')
        },
        visibleRange() {
            return {
                start: this.monthDate.startOf('month').startOf('isoWeek'),
                end: this.monthDate.endOf('month').endOf('isoWeek'),
            }
        },
        weekdayLabels() {
            const firstDay = dayjs().startOf('isoWeek')
            return Array.from({ length: 7 }, (_, index) => firstDay.add(index, 'day').format('dd'))
        },
        weeks() {
            const days = []
            let cursor = this.visibleRange.start

            while (
                cursor.isBefore(this.visibleRange.end) ||
                cursor.isSame(this.visibleRange.end, 'day')
            ) {
                days.push({
                    key: cursor.format('YYYY-MM-DD'),
                    label: cursor.format('D'),
                    date: cursor,
                    inMonth: cursor.month() === this.monthDate.month(),
                })
                cursor = cursor.add(1, 'day')
            }

            const weeks = []
            for (let i = 0; i < days.length; i += 7) {
                weeks.push({
                    key: days[i]?.key ?? '',
                    weekNumber: days[i]?.date.isoWeek() ?? 0,
                    days: days.slice(i, i + 7),
                })
            }
            return weeks
        },
        /**
         * Ergänzt alle Termine um die für die Monatsansicht benötigten Segmente.
         *
         * @returns {import('../calendarTypes').NormalizedCalendarEvent[]} Normalisierte Termine.
         */
        normalizedEvents() {
            return this.events.map((event) => {
                const startMoment = dayjs(event.start)
                const lastDisplayMoment = this.eventLastDisplayDay(event)
                const firstEventDay = startMoment.startOf('day')
                const lastEventDay = lastDisplayMoment.startOf('day')

                return /** @type {import('../calendarTypes').NormalizedCalendarEvent} */ ({
                    ...event,
                    segmentKey: `${event.id}_${event.start}`,
                    segment: {
                        isMultiDay:
                            firstEventDay.isValid() &&
                            lastEventDay.isValid() &&
                            !firstEventDay.isSame(lastEventDay, 'day'),
                        firstEventDay,
                        lastEventDay,
                        isFirstDay: true,
                        isLastDay: true,
                        continuesBefore: false,
                        continuesAfter: false,
                    },
                })
            })
        },
        /**
         * Gruppiert die eintägigen Termine nach Tagen.
         *
         * @returns {Record<string, import('../calendarTypes').NormalizedCalendarEvent[]>} Termine je Tag.
         */
        singleDayEventsByDay() {
            return this.normalizedEvents
                .filter((event) => !event.segment.isMultiDay)
                .reduce((result, event) => {
                    const dayKey = event.segment.firstEventDay.format('YYYY-MM-DD')
                    if (!result[dayKey]) result[dayKey] = []
                    result[dayKey].push(event)
                    result[dayKey].sort((a, b) => {
                        const aStart = dayjs(a.start).valueOf()
                        const bStart = dayjs(b.start).valueOf()
                        if (aStart !== bStart) return aStart - bStart
                        return a.title.localeCompare(b.title, 'de')
                    })
                    return result
                }, /** @type {Record<string, import('../calendarTypes').NormalizedCalendarEvent[]>} */ ({}))
        },
        /**
         * Gruppiert alle Termine nach den Tagen, die sie abdecken.
         *
         * @returns {Record<string, import('../calendarTypes').NormalizedCalendarEvent[]>} Termine je Tag.
         */
        eventsCoveringDay() {
            return this.normalizedEvents.reduce((result, event) => {
                this.eventCoverageDays(event).forEach((day) => {
                    const dayKey = day.format('YYYY-MM-DD')
                    if (!result[dayKey]) result[dayKey] = []
                    result[dayKey].push(event)
                })
                return result
            }, /** @type {Record<string, import('../calendarTypes').NormalizedCalendarEvent[]>} */ ({}))
        },
        /**
         * Verteilt die mehrtägigen Termine kollisionsfrei auf Zeilen je Woche.
         *
         * @returns {Record<string, import('../calendarTypes').NormalizedCalendarEvent[][]>} Zeilen je Woche.
         */
        multiDayEventRowsByWeek() {
            return this.weeks.reduce((result, week) => {
                const spanEvents = this.normalizedEvents
                    .filter((event) => event.segment.isMultiDay)
                    .map((event) => this.createWeekSpanSegment(event, week))
                    .filter(
                        /**
                         * Entfernt Segmente, die keine Woche überschneiden.
                         *
                         * @returns {item is import('../calendarTypes').NormalizedCalendarEvent} Ob ein Segment vorhanden ist.
                         */
                        (item) => item !== null,
                    )
                    .sort((a, b) => {
                        const aStart = a.segment.startColumn ?? 0
                        const bStart = b.segment.startColumn ?? 0
                        if (aStart !== bStart) return aStart - bStart
                        const aSpan = a.segment.columnSpan ?? 0
                        const bSpan = b.segment.columnSpan ?? 0
                        if (aSpan !== bSpan) return bSpan - aSpan
                        return a.title.localeCompare(b.title, 'de')
                    })

                /** @type {import('../calendarTypes').NormalizedCalendarEvent[][]} */
                const rows = []
                spanEvents.forEach((event) => {
                    let targetRow = rows.find((row) => !this.eventRowHasCollision(row, event))
                    if (!targetRow) {
                        targetRow = []
                        rows.push(targetRow)
                    }
                    targetRow.push(event)
                })

                result[week.key] = rows
                return result
            }, /** @type {Record<string, import('../calendarTypes').NormalizedCalendarEvent[][]>} */ ({}))
        },
    },
    watch: {
        date() {
            this.loadEvents()
        },
        calendar() {
            this.loadEvents()
        },
    },
    mounted() {
        this.loadEvents()
    },
    methods: {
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
         * Schließt den Dialog zum Anlegen eines Termins.
         *
         * @returns {void}
         */
        closeCreateModal() {
            this.createModalVisible = false
            this.selectedCreateDay = null
        },
        /**
         * Öffnet den Dialog zum Anlegen eines Termins an einem Tag.
         *
         * @param {string} dayKey Kennung des Tages im Format YYYY-MM-DD.
         * @returns {void}
         */
        openCreateModal(dayKey) {
            if (!this.createCityOptions.length) return
            this.selectedCreateDay = dayKey
            this.createModalVisible = true
        },
        /**
         * Lädt alle Termine im sichtbaren Zeitraum.
         *
         * @returns {void}
         */
        loadEvents() {
            this.loading = true
            this.events = []

            if (!this.calendarFilter) {
                this.loading = false
                return
            }

            this.apiClient()
                .get(
                    route('api.events.range', {
                        calendar: this.calendarFilter,
                        start: this.visibleRange.start.format('YYYY-MM-DD HH:mm:ss'),
                        end: this.visibleRange.end.format('YYYY-MM-DD HH:mm:ss'),
                    }),
                )
                .then((response) => {
                    this.events = response.data.data || []
                    this.loading = false
                })
                .catch(() => {
                    this.loading = false
                })
        },
        /**
         * Gibt die eintägigen Termine eines Tages zurück.
         *
         * @param {string} dayKey Kennung des Tages.
         * @returns {import('../calendarTypes').NormalizedCalendarEvent[]} Termine des Tages.
         */
        visibleEvents(dayKey) {
            return this.singleDayEventsByDay[dayKey] || []
        },
        /**
         * Prüft, ob ein Tag keine Termine enthält.
         *
         * @param {string} dayKey Kennung des Tages.
         * @returns {boolean} Ob der Tag leer ist.
         */
        dayHasNoEvents(dayKey) {
            return (this.eventsCoveringDay[dayKey] || []).length === 0
        },
        /**
         * Gibt die Terminzeilen einer Woche zurück.
         *
         * @param {import('../calendarTypes').CalendarGridWeek} week Woche der Monatsansicht.
         * @returns {import('../calendarTypes').NormalizedCalendarEvent[][]} Terminzeilen.
         */
        weekSpanRows(week) {
            return this.multiDayEventRowsByWeek[week.key] || []
        },
        /**
         * Ermittelt die CSS-Klassen einer Zelle.
         *
         * @param {import('../calendarTypes').CalendarGridDay} day Tag der Monatsansicht.
         * @returns {Record<string, boolean>} CSS-Klassen.
         */
        dayCellClasses(day) {
            return {
                'outside-month': !day.inMonth,
                today: this.isToday(day.date),
                'has-events': !this.dayHasNoEvents(day.key),
            }
        },
        /**
         * Ermittelt die CSS-Klassen einer Terminkarte.
         *
         * @param {import('../calendarTypes').NormalizedCalendarEvent} event Normalisierter Termin.
         * @returns {Record<string, boolean | undefined>} CSS-Klassen.
         */
        eventCardClasses(event) {
            return {
                'event-readonly': !!event.isReadOnly,
                'event-multiday': !!event.segment?.isMultiDay,
                'event-continues-before': !!event.segment?.continuesBefore,
                'event-continues-after': !!event.segment?.continuesAfter,
            }
        },
        /**
         * Prüft, ob ein Datum der heutige Tag ist.
         *
         * @param {import('dayjs').Dayjs} date Zu prüfendes Datum.
         * @returns {boolean} Ob es sich um heute handelt.
         */
        isToday(date) {
            return date.isSame(dayjs(), 'day')
        },
        /**
         * Erzeugt die individuellen Farbvariablen eines Termins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {Record<string, string>} CSS-Variablen.
         */
        eventStyle(event) {
            const customStyle = event.customStyle || {}
            const resolvedBackgroundColor = customStyle.backgroundColor || '#eff3f7'
            const useAllDayHighlight =
                event.isAllday &&
                ['#fff', '#ffffff', 'white', 'rgb(255, 255, 255)'].includes(
                    String(resolvedBackgroundColor).trim().toLowerCase(),
                )
            const backgroundColor = useAllDayHighlight ? '#fff3cd' : resolvedBackgroundColor
            const borderColor =
                customStyle.borderColor || (useAllDayHighlight ? '#f0d68f' : backgroundColor)
            const color = customStyle.color || '#212529'

            return {
                '--event-bg': backgroundColor,
                '--event-border': borderColor,
                '--event-color': color,
            }
        },
        /**
         * Erzeugt den Stil eines mehrtägigen Terminsegments.
         *
         * @param {import('../calendarTypes').NormalizedCalendarEvent} event Normalisierter Termin.
         * @returns {Record<string, string>} CSS-Eigenschaften.
         */
        eventSpanStyle(event) {
            return {
                ...this.eventStyle(event),
                gridColumn: `${event.segment.startColumn} / span ${event.segment.columnSpan}`,
            }
        },
        /**
         * Erzeugt den Tooltip eines Termins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {string} Tooltip-Text.
         */
        eventTooltip(event) {
            const parts = [event.title]
            const timeLabel = this.eventRangeLabel(event)
            if (timeLabel) parts.push(timeLabel)
            if (event.location) parts.push(event.location)
            return parts.join(' | ')
        },
        /**
         * Beschreibt die Uhrzeit eines Termins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {string} Zeitliche Beschreibung.
         */
        eventTimeLabel(event) {
            if (event.segment?.isMultiDay) {
                if (event.isAllday) {
                    if (event.segment.isFirstDay && event.segment.isLastDay) {
                        return (
                            dayjs(event.start).locale('de').format('DD.MM.') +
                            ' - ' +
                            this.eventLastDisplayDay(event).locale('de').format('DD.MM.')
                        )
                    }
                    if (event.segment.isFirstDay) return 'Beginnt'
                    if (event.segment.isLastDay) return 'Endet'
                    return 'Laufend'
                }

                const start = dayjs(event.start).locale('de')
                const end = dayjs(event.end).locale('de')
                if (event.segment.isFirstDay && event.segment.isLastDay) {
                    if (start.isValid() && end.isValid()) {
                        return start.format('DD.MM. HH:mm') + ' -> ' + end.format('DD.MM. HH:mm')
                    }
                    return 'Laufend'
                }
                if (event.segment.isFirstDay)
                    return start.isValid() ? start.format('HH:mm') + ' ->' : 'Beginnt'
                if (event.segment.isLastDay)
                    return end.isValid() ? '-> ' + end.format('HH:mm') : 'Endet'
                return 'Laufend'
            }

            if (event.isAllday) return 'Ganztägig'

            const start = dayjs(event.start).locale('de')
            if (!start.isValid()) return ''
            return start.format('HH:mm')
        },
        /**
         * Beschreibt den gesamten Zeitraum eines Termins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {string} Zeitraum-Beschreibung.
         */
        eventRangeLabel(event) {
            const start = dayjs(event.start).locale('de')
            const end = dayjs(event.end).locale('de')
            const lastDisplayDay = this.eventLastDisplayDay(event).locale('de')

            if (!start.isValid() || !end.isValid()) return ''

            if (event.isAllday) {
                if (lastDisplayDay.isSame(start, 'day')) return 'Ganztägig'
                return start.format('DD.MM.YYYY') + ' bis ' + lastDisplayDay.format('DD.MM.YYYY')
            }

            if (start.isSame(end, 'day')) {
                return start.format('DD.MM.YYYY HH:mm') + ' bis ' + end.format('HH:mm')
            }

            return start.format('DD.MM.YYYY HH:mm') + ' bis ' + end.format('DD.MM.YYYY HH:mm')
        },
        /**
         * Ermittelt den letzten sichtbaren Tag eines Termins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {import('dayjs').Dayjs} Letzter sichtbarer Tag.
         */
        eventLastDisplayDay(event) {
            const start = dayjs(event.start)
            const end = dayjs(event.end)

            if (!start.isValid()) return start
            if (!end.isValid() || !end.isAfter(start)) return start

            return end.startOf('day').isSame(end) ? end.subtract(1, 'millisecond') : end
        },
        /**
         * Ermittelt alle Tage im sichtbaren Zeitraum, die der Termin abdeckt.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {import('dayjs').Dayjs[]} Abgedeckte Tage.
         */
        eventCoverageDays(event) {
            const start = dayjs(event.start)
            const lastDisplayMoment = this.eventLastDisplayDay(event)

            if (!start.isValid() || !lastDisplayMoment.isValid()) return []

            const firstVisibleDay = this.visibleRange.start.startOf('day')
            const lastVisibleDay = this.visibleRange.end.startOf('day')
            const firstEventDay = start.startOf('day')
            const lastEventDay = lastDisplayMoment.startOf('day')

            if (lastEventDay.isBefore(firstVisibleDay) || firstEventDay.isAfter(lastVisibleDay))
                return []

            const segmentStartDay = firstEventDay.isBefore(firstVisibleDay)
                ? firstVisibleDay
                : firstEventDay
            const segmentEndDay = lastEventDay.isAfter(lastVisibleDay)
                ? lastVisibleDay
                : lastEventDay
            const totalDays = segmentEndDay.diff(segmentStartDay, 'day')

            return Array.from({ length: totalDays + 1 }, (_, index) =>
                segmentStartDay.add(index, 'day'),
            )
        },
        /**
         * Schneidet einen mehrtägigen Termin auf eine Woche der Monatsansicht zu.
         *
         * @param {import('../calendarTypes').NormalizedCalendarEvent} event Normalisierter Termin.
         * @param {import('../calendarTypes').CalendarGridWeek} week Woche der Monatsansicht.
         * @returns {import('../calendarTypes').NormalizedCalendarEvent | null} Zugeschnittenes Segment.
         */
        createWeekSpanSegment(event, week) {
            const firstWeekDay = week.days[0]
            const lastWeekDay = week.days[6]
            if (!firstWeekDay || !lastWeekDay) return null

            const weekStart = firstWeekDay.date.startOf('day')
            const weekEnd = lastWeekDay.date.startOf('day')
            const firstEventDay = event.segment.firstEventDay
            const lastEventDay = event.segment.lastEventDay

            if (lastEventDay.isBefore(weekStart) || firstEventDay.isAfter(weekEnd)) return null

            const segmentStartDay = firstEventDay.isBefore(weekStart) ? weekStart : firstEventDay
            const segmentEndDay = lastEventDay.isAfter(weekEnd) ? weekEnd : lastEventDay
            const startColumn = segmentStartDay.diff(weekStart, 'day') + 1
            const columnSpan = segmentEndDay.diff(segmentStartDay, 'day') + 1
            const continuesBefore = segmentStartDay.isAfter(firstEventDay)
            const continuesAfter = segmentEndDay.isBefore(lastEventDay)

            return /** @type {import('../calendarTypes').NormalizedCalendarEvent} */ ({
                ...event,
                segmentKey: `${event.id}_${event.start}_${week.key}_${startColumn}_${columnSpan}`,
                segment: {
                    ...event.segment,
                    startColumn,
                    columnSpan,
                    continuesBefore,
                    continuesAfter,
                    isFirstDay: segmentStartDay.isSame(firstEventDay, 'day'),
                    isLastDay: segmentEndDay.isSame(lastEventDay, 'day'),
                },
            })
        },
        /**
         * Prüft, ob ein Segment mit einer bestehenden Zeile kollidiert.
         *
         * @param {import('../calendarTypes').NormalizedCalendarEvent[]} row Bestehende Zeile.
         * @param {import('../calendarTypes').NormalizedCalendarEvent} spanEvent Neues Segment.
         * @returns {boolean} Ob eine Kollision vorliegt.
         */
        eventRowHasCollision(row, spanEvent) {
            const spanStart = spanEvent.segment.startColumn ?? 0
            const spanEnd = spanStart + (spanEvent.segment.columnSpan ?? 0) - 1

            return row.some((existingEvent) => {
                const existingStart = existingEvent.segment.startColumn ?? 0
                const existingEnd = existingStart + (existingEvent.segment.columnSpan ?? 0) - 1
                return spanStart <= existingEnd && spanEnd >= existingStart
            })
        },
        /**
         * Gibt den Ort eines Termins für die Anzeige zurück.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {string} Ortsangabe.
         */
        eventLocationLabel(event) {
            return event.location || '\u00A0'
        },
        /**
         * Öffnet die Bearbeitung eines Gottesdienstes.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {void}
         */
        editEvent(event) {
            if (event.isReadOnly === true || !event.raw?.event_slug) return
            this.$inertia.get(route('service.edit', { service: event.raw.event_slug }))
        },
        /**
         * Öffnet die Bearbeitung eines Einzeltermins.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {void}
         */
        editOccurence(event) {
            if (event.isReadOnly === true) return
            this.$inertia.get(route('occurence.edit', { occurence: event.raw?.occurence_id }))
        },
        /**
         * Löscht einen Einzeltermin nach Rückfrage.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {void}
         */
        deleteOccurence(event) {
            if (event.isReadOnly === true) return
            if (!confirm('Willst du diesen Einzeltermin wirklich löschen?')) return

            this.apiClient()
                .delete(route('api.occurence.destroy', { occurence: event.raw?.occurence_id }))
                .then(() => {
                    this.events = this.events.filter(
                        (item) => item.raw?.occurence_id !== event.raw?.occurence_id,
                    )
                })
        },
        /**
         * Verschiebt einen Termin nach Rückfrage in den Papierkorb.
         *
         * @param {import('../calendarTypes').CalendarEvent} event Termin.
         * @returns {void}
         */
        deleteEvent(event) {
            if (event.isReadOnly === true) return
            if (event.raw?.isRecurring) {
                this.deleteOccurence(event)
                return
            }

            if (
                !confirm(
                    'Willst du diese Veranstaltung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return

            this.apiClient()
                .delete(route('api.service.destroy', { service: event.raw?.event_slug }))
                .then(() => {
                    this.events = this.events.filter(
                        (item) => item.raw?.event_id !== event.raw?.event_id,
                    )
                })
        },
        /**
         * Öffnet die Anlegung eines Termins für eine Gemeinde am ausgewählten Tag.
         *
         * @param {import('../calendarTypes').CalendarId} cityId Kennung der Gemeinde.
         * @returns {void}
         */
        createEventAtDay(cityId) {
            if (!cityId || !this.selectedCreateDay) return
            this.createModalVisible = false
            this.$inertia.get(
                route('event.create', {
                    filter: 'city:' + cityId,
                    date: this.selectedCreateDay,
                }),
            )
        },
    },
}
</script>

<style scoped>
.events-month {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    height: 100%;
    min-height: 0;
    padding: 0;
}

.events-grid-wrapper {
    flex: 1 1 auto;
    height: 100%;
    min-height: 0;
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    background: #fff;
    overflow: hidden;
}

.events-grid-frame {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    min-width: 70rem;
}

.events-weekdays {
    display: grid;
    grid-template-columns: 3.25rem repeat(7, minmax(0, 1fr));
    flex: 0 0 auto;
    border-bottom: 1px solid #dee2e6;
}

.events-weeks {
    display: grid;
    grid-template-rows: repeat(6, minmax(max-content, 1fr));
    flex: 1 1 auto;
    min-height: 0;
    height: 100%;
    overflow: auto;
}

.events-week-row {
    display: grid;
    grid-template-columns: 3.25rem repeat(7, minmax(0, 1fr));
    align-items: stretch;
    min-height: 0;
}

.week-content {
    display: flex;
    flex-direction: column;
    grid-column: 2 / span 7;
    min-width: 0;
    border-bottom: 1px solid #dee2e6;
}

.week-day-headers {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    min-width: 0;
}

.day-header-cell {
    min-width: 0;
    padding: 0.4rem 0.4rem 0.2rem;
    border-right: 1px solid #dee2e6;
    background: #fff;
    cursor: pointer;
}

.week-span-rows {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    padding: 0 0.35rem 0.35rem;
    background: #fff;
}

.week-span-row {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    gap: 0.25rem;
    min-width: 0;
}

.week-days-grid {
    display: grid;
    grid-template-columns: repeat(7, minmax(0, 1fr));
    min-width: 0;
}

.week-header,
.weekday-header {
    padding: 0.75rem 0.5rem;
    background: #f8f9fa;
    font-size: 0.78rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #5c6b77;
}

.week-header {
    display: flex;
    align-items: center;
    justify-content: center;
    border-right: 1px solid #dee2e6;
}

.week-number-cell {
    display: flex;
    align-items: flex-start;
    justify-content: center;
    padding: 0.55rem 0.15rem;
    border-right: 1px solid #dee2e6;
    border-bottom: 1px solid #dee2e6;
    background: #f8f9fa;
    color: #6c757d;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1;
}

.skeleton-week-number {
    background: #f8f9fa;
}

.day-cell {
    min-width: 0;
    min-height: 5.8rem;
    border-right: 1px solid #dee2e6;
    background: #fff;
    overflow: hidden;
    cursor: pointer;
}

.day-shell {
    display: flex;
    flex-direction: column;
    gap: 0.3rem;
    min-height: 100%;
    width: 100%;
    min-width: 0;
    padding: 0 0.4rem 0.4rem;
    box-sizing: border-box;
}

.day-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.35rem;
    width: 100%;
    min-width: 0;
}

.day-number {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 2rem;
    padding: 0.15rem 0.5rem;
    border-radius: 999px;
    background: #f1f3f5;
    color: #495057;
    font-size: 0.78rem;
    font-weight: 700;
}

.day-events {
    display: flex;
    flex-direction: column;
    gap: 0.25rem;
    width: 100%;
    min-width: 0;
}

.day-create-hint {
    display: flex;
    align-items: center;
    gap: 0.35rem;
    margin-top: auto;
    color: #adb5bd;
    font-size: 0.72rem;
    line-height: 1.1;
    opacity: 0.8;
    pointer-events: none;
}

.event-card {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 0.1rem;
    position: relative;
    width: 100%;
    max-width: 100%;
    min-height: 2.65rem;
    padding: 0.25rem 0.4rem;
    border: 1px solid var(--event-border);
    border-left-width: 4px;
    border-radius: 0.4rem;
    background: var(--event-bg);
    color: var(--event-color);
    text-align: left;
    box-shadow: 0 1px 1px rgb(15 23 42 / 0.04);
    transition:
        transform 0.15s ease,
        box-shadow 0.15s ease;
    box-sizing: border-box;
}

.event-multiday {
    border-left-width: 6px;
}

.event-span-card {
    width: auto;
    min-width: 0;
    min-height: 2.4rem;
}

.event-continues-before {
    border-top-left-radius: 0.15rem;
    border-bottom-left-radius: 0.15rem;
}

.event-continues-after {
    border-top-right-radius: 0.15rem;
    border-bottom-right-radius: 0.15rem;
}

.event-headline {
    display: flex;
    align-items: baseline;
    gap: 0.35rem;
    width: 100%;
    min-width: 0;
}

.event-card:hover,
.event-card:focus {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgb(15 23 42 / 0.12);
}

.event-readonly {
    cursor: not-allowed;
}

.event-time {
    flex: 0 0 auto;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    opacity: 0.85;
}

.event-title {
    display: block;
    flex: 1 1 auto;
    min-width: 0;
    overflow: hidden;
    font-size: 0.76rem;
    font-weight: 600;
    line-height: 1.2;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.event-location {
    display: block;
    overflow: hidden;
    width: 100%;
    min-width: 0;
    min-height: 0.8rem;
    font-size: 0.68rem;
    line-height: 1.15;
    opacity: 0.8;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.event-overlay {
    position: absolute;
    inset: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0.35rem;
    background: rgb(33 37 41 / 0.55);
    opacity: 0;
    transition: opacity 0.15s ease;
}

.event-card:hover .event-overlay,
.event-card:focus-within .event-overlay {
    opacity: 1;
}

.event-overlay-buttons {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 0.25rem;
}

.outside-month {
    background: #fbfcfd;
}

.outside-month .day-number {
    background: transparent;
    color: #9aa4af;
}

.today {
    background-image: linear-gradient(180deg, rgb(13 110 253 / 0.04), transparent 28%);
}

.today .day-number {
    background: #0d6efd;
    color: #fff;
}

.has-events {
    background-color: #fff;
}

.events-loading .day-cell {
    background: #fff;
}

.week-days-grid > .day-cell:last-child {
    border-right: 0;
}

.week-day-headers > .day-header-cell:last-child {
    border-right: 0;
}

.create-city-buttons {
    display: flex;
    flex-direction: column;
    gap: 0.5rem;
}

.create-city-buttons .btn {
    width: 100%;
}

.skeleton-day-number,
.skeleton-event {
    border-radius: 0.45rem;
    background: linear-gradient(90deg, #f3f5f7 25%, #e7ebef 37%, #f3f5f7 63%);
    background-size: 400% 100%;
    animation: skeleton-shimmer 1.4s ease infinite;
}

.skeleton-day-number {
    width: 2.5rem;
    height: 1.75rem;
}

.skeleton-event {
    width: 100%;
    height: 3rem;
}

@keyframes skeleton-shimmer {
    0% {
        background-position: 100% 50%;
    }
    100% {
        background-position: 0 50%;
    }
}

@media (max-width: 991.98px) {
    .events-weekdays,
    .events-grid-frame {
        min-width: 52rem;
    }

    .events-weekdays,
    .events-week-row {
        grid-template-columns: 2.6rem repeat(7, minmax(0, 1fr));
    }

    .day-cell {
        min-height: 6rem;
    }

    .day-shell {
        padding: 0.35rem;
    }

    .event-title,
    .event-location {
        font-size: 0.66rem;
    }
}
</style>
