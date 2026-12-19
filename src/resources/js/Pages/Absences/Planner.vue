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
        :title="pageTitle"
        no-content-header
        no-padding
        no-outer-padding
    >
        <template #navbar-left>
            <AbsenceNav
                :year="year ?? 0"
                :month="month ?? 0"
                :years="years"
            />
        </template>
        <template #navbar-right>
            <div
                v-if="plannerVisibilityUsers.length || exportScopeOptions.length"
                class="planner-topbar-actions"
            >
                <div
                    v-if="exportScopeOptions.length"
                    class="dropdown d-inline-block me-2"
                >
                    <button
                        id="plannerBestatterExportDropdown"
                        type="button"
                        class="btn btn-outline-secondary dropdown-toggle"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                    >
                        <span class="mdi mdi-file-pdf-box" /> Bestatter-PDF
                    </button>
                    <form
                        class="dropdown-menu dropdown-menu-end p-3 planner-export-form"
                        method="get"
                        :action="route('absences.export')"
                        target="_blank"
                        aria-labelledby="plannerBestatterExportDropdown"
                    >
                        <label
                            class="form-label"
                            for="bestatter-export-scope"
                            >Pool oder Gemeinde</label
                        >
                        <select
                            id="bestatter-export-scope"
                            name="scope"
                            class="form-select mb-2"
                            required
                        >
                            <option
                                v-for="option in exportScopeOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </option>
                        </select>
                        <label
                            class="form-label"
                            for="bestatter-export-from"
                            >Von</label
                        >
                        <input
                            id="bestatter-export-from"
                            class="form-control mb-2"
                            type="date"
                            name="from"
                            :value="exportDefaults['from']"
                            required
                        />
                        <label
                            class="form-label"
                            for="bestatter-export-to"
                            >Bis</label
                        >
                        <input
                            id="bestatter-export-to"
                            class="form-control mb-3"
                            type="date"
                            name="to"
                            :value="exportDefaults['to']"
                            required
                        />
                        <button
                            class="btn btn-primary w-100"
                            type="submit"
                        >
                            PDF herunterladen
                        </button>
                    </form>
                </div>
                <div
                    v-if="plannerVisibilityUsers.length"
                    class="btn-group"
                    role="group"
                >
                    <button
                        id="plannerVisibilityDropdown"
                        type="button"
                        class="btn btn-outline-secondary dropdown-toggle planner-visibility-toggle"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                    >
                        <span class="mdi mdi-account-multiple-outline" />
                        <span class="d-none d-md-inline"> Angezeigte Personen </span>
                        <span class="badge rounded-pill bg-secondary ms-1">
                            {{ activeToggleableUsersCount }}/{{ plannerVisibilityUsers.length }}
                        </span>
                    </button>
                    <div
                        class="dropdown-menu dropdown-menu-end planner-visibility-dropdown"
                        aria-labelledby="plannerVisibilityDropdown"
                    >
                        <template
                            v-for="section in plannerVisibilitySections"
                            :key="section.label"
                        >
                            <div class="dropdown-header">
                                {{ section.label }}
                            </div>
                            <button
                                v-for="user in section.users"
                                :key="'toggle-' + user.id"
                                type="button"
                                class="dropdown-item planner-visibility-item"
                                @click.prevent.stop="togglePinned(user)"
                            >
                                <span class="planner-visibility-name">{{
                                    formatUserName(user)
                                }}</span>
                                <span
                                    class="badge rounded-pill"
                                    :class="user.pinned ? 'bg-success text-dark' : 'bg-secondary'"
                                >
                                    {{ user.pinned ? 'An' : 'Aus' }}
                                </span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </template>

        <div class="planner-page">
            <Card class="planner-card">
                <CardBody class="p-0 planner-card-body">
                    <div class="table-responsive tbl-absences">
                        <table
                            class="table table-bordered table-hover table-sm mb-0 absence-planner-table"
                        >
                            <thead>
                                <tr>
                                    <th class="planner-sticky-column planner-name-header">
                                        Person
                                    </th>
                                    <th
                                        v-for="day in calendarDays"
                                        :key="day.key"
                                        class="cal-cell text-center planner-day-header"
                                        :class="headerDayClass(day)"
                                    >
                                        <div class="fw-semibold">
                                            {{ day.weekdayShort }}
                                        </div>
                                        <div>{{ day.dayOfMonth }}</div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody v-if="loadingUsers && !sections.length">
                                <tr
                                    v-for="index in skeletonRowCount"
                                    :key="'planner-skeleton-' + index"
                                    class="planner-skeleton-row"
                                >
                                    <th class="user-name planner-sticky-column">
                                        <div class="planner-skeleton planner-skeleton-name" />
                                    </th>
                                    <td
                                        v-for="day in calendarDays"
                                        :key="'planner-skeleton-cell-' + index + '-' + day.key"
                                        class="cal-cell"
                                    >
                                        <div class="planner-skeleton planner-skeleton-cell" />
                                    </td>
                                </tr>
                            </tbody>
                            <tbody
                                v-for="(category, categoryIndex) in sections"
                                :key="category"
                            >
                                <tr
                                    v-if="categoryIndex > 0"
                                    class="category-header"
                                    @click="toggleRow(category)"
                                >
                                    <th
                                        :colspan="sectionColumnCount"
                                        class="planner-sticky-column"
                                    >
                                        <div
                                            class="d-flex align-items-center justify-content-between gap-2"
                                        >
                                            <span>
                                                <span
                                                    :class="
                                                        openSections[category]
                                                            ? 'mdi mdi-chevron-down'
                                                            : 'mdi mdi-chevron-right'
                                                    "
                                                />
                                                <span class="mdi mdi-account-multiple" />
                                                {{ category }}
                                            </span>
                                            <span class="badge bg-light text-dark border">
                                                {{ users[category]?.length || 0 }}
                                            </span>
                                        </div>
                                    </th>
                                </tr>
                                <template
                                    v-for="user in users[category]"
                                    :key="user.id"
                                >
                                    <tr
                                        v-if="openSections[category] && userDays[user.id]"
                                        :key="userRowKey(category, user)"
                                        class="planner-row-compact"
                                    >
                                        <th class="user-name planner-sticky-column">
                                            <div
                                                class="d-flex justify-content-between align-items-start gap-2"
                                            >
                                                <div>
                                                    <div class="planner-user-label">
                                                        {{ formatUserName(user) }}
                                                    </div>
                                                </div>
                                                <div
                                                    v-if="user.canEdit"
                                                    class="btn-group btn-group-sm planner-user-actions"
                                                    role="group"
                                                >
                                                    <button
                                                        type="button"
                                                        class="btn btn-success me-1"
                                                        :data-dusk="'create-absence-' + user.id"
                                                        title="Neue Abwesenheit anlegen"
                                                        @click.prevent="
                                                            openAbsenceCreateModal(user)
                                                        "
                                                    >
                                                        <span class="mdi mdi-briefcase-plus" />
                                                    </button>
                                                    <button
                                                        v-if="availablePools(user).length > 0"
                                                        type="button"
                                                        class="btn btn-primary"
                                                        :data-dusk="'create-poolmaster-' + user.id"
                                                        title="Poolmaster:in anlegen"
                                                        @click.prevent="
                                                            openPoolmasterCreateModal(user)
                                                        "
                                                    >
                                                        <span class="mdi mdi-account-tie" />
                                                    </button>
                                                </div>
                                            </div>
                                        </th>
                                        <template
                                            v-for="day in calendarDays"
                                            :key="day.key + '-' + user.id"
                                        >
                                            <td
                                                v-if="getUserDay(user, day)?.show"
                                                class="cal-cell"
                                                :class="cellClass(user, day)"
                                                :title="cellTitle(user, day)"
                                                :colspan="colspan(user, day)"
                                                @click="
                                                    edit(user, day, getUserDay(user, day)?.absence)
                                                "
                                            >
                                                <div
                                                    v-if="getUserDay(user, day)?.duration"
                                                    class="absence"
                                                    :title="cellTitle(user, day)"
                                                    :class="{
                                                        editable: canEditCell(
                                                            user,
                                                            getUserDay(user, day)?.absence,
                                                        ),
                                                    }"
                                                >
                                                    <strong>{{
                                                        getUserDay(user, day)?.absence?.user?.name
                                                    }}</strong>
                                                    <span v-if="showAbsenceReason(user, day)">
                                                        ({{
                                                            getUserDay(user, day)?.absence?.reason
                                                        }})
                                                    </span>
                                                </div>
                                                <div
                                                    v-else
                                                    class="cell-hitarea"
                                                    :aria-label="cellTitle(user, day)"
                                                    :title="cellTitle(user, day)"
                                                />
                                            </td>
                                        </template>
                                    </tr>
                                    <tr
                                        v-else-if="
                                            openSections[category] && isUserDaysLoading(user)
                                        "
                                        :key="userRowKey(category, user) + '-loading'"
                                        class="planner-skeleton-row"
                                    >
                                        <th class="user-name planner-sticky-column">
                                            <div
                                                class="d-flex justify-content-between align-items-start gap-2"
                                            >
                                                <div>
                                                    <div class="planner-user-label">
                                                        {{ formatUserName(user) }}
                                                    </div>
                                                </div>
                                                <div
                                                    v-if="user.canEdit"
                                                    class="btn-group btn-group-sm planner-user-actions"
                                                    role="group"
                                                >
                                                    <span
                                                        class="planner-skeleton planner-skeleton-button"
                                                    />
                                                    <span
                                                        v-if="pools.length > 0"
                                                        class="planner-skeleton planner-skeleton-button"
                                                    />
                                                </div>
                                            </div>
                                        </th>
                                        <td
                                            v-for="day in calendarDays"
                                            :key="user.id + '-loading-' + day.key"
                                            class="cal-cell"
                                        >
                                            <div class="planner-skeleton planner-skeleton-cell" />
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </CardBody>
            </Card>
        </div>

        <Modal
            v-if="activeAbsenceCreateUser"
            title="Neue Abwesenheit anlegen"
            close-button-label="Anlegen"
            cancel-button-label="Abbrechen"
            max-width="54rem"
            data-dusk="absence-create-modal"
            @close="createAbsenceForRange(activeAbsenceCreateUser)"
            @cancel="closeCreateModals"
        >
            <p class="mb-3">
                Neue Abwesenheit für
                <strong
                    >{{ formatUserName(activeAbsenceCreateUser) }}. Bitte wähle Anfangs- und
                    Enddatum.</strong
                >
            </p>
            <DateRangeInput
                label="Zeitraum"
                inline
                :model-value="draftAbsenceRange(activeAbsenceCreateUser)"
                @update:model-value="setDraftAbsenceRange(activeAbsenceCreateUser, $event)"
            />
        </Modal>

        <Modal
            v-if="activePoolmasterCreateUser"
            title="Poolmaster:in anlegen"
            close-button-label="Anlegen"
            cancel-button-label="Abbrechen"
            max-width="54rem"
            data-dusk="poolmaster-create-modal"
            @close="createPoolmasterForRange(activePoolmasterCreateUser)"
            @cancel="closeCreateModals"
        >
            <p class="mb-3">
                Neuen Poolmaster-Einsatz für
                <strong>{{ formatUserName(activePoolmasterCreateUser) }}</strong>
            </p>
            <label class="form-label">Pool</label>
            <select
                class="form-select mb-3"
                :value="selectedPoolId(activePoolmasterCreateUser)"
                @change="setSelectedPoolId(activePoolmasterCreateUser, $event)"
            >
                <option
                    v-for="pool in availablePools(activePoolmasterCreateUser)"
                    :key="pool.id"
                    :value="pool.id"
                >
                    {{ pool.name }}
                </option>
            </select>
            <DateRangeInput
                label="Zeitraum"
                inline
                :model-value="draftPoolmasterRange(activePoolmasterCreateUser)"
                @update:model-value="setDraftPoolmasterRange(activePoolmasterCreateUser, $event)"
            />
        </Modal>
    </admin-layout>
</template>

<script>
import { DateTime } from 'luxon'
import AbsenceNav from './AbsenceNav.vue'
import Card from '../../components/Ui/cards/card.vue'
import CardBody from '../../components/Ui/cards/cardBody.vue'
import DateRangeInput from '../../components/Ui/elements/DateRangeInput.vue'
import Modal from '../../components/Ui/modals/Modal.vue'
import {
    serializePlannerDateToBerlinDateString,
    serializePlannerDateToUtc,
} from '../../helpers/plannerDates'

/**
 * @typedef {{
 *   pastorPluralLabel: () => string,
 *   normalizeOpenSections: (sectionConfig: import('./PlannerTypes').PlannerOpenSections | null | undefined, defaults: import('./PlannerTypes').PlannerOpenSections) => import('./PlannerTypes').PlannerOpenSections
 * }} PlannerDataMethods Methoden, die beim Initialisieren der Daten verfügbar sind.
 */

/**
 * Datumswert aus den Inertia-Props, der zusätzlich ein numerisches Datum sein kann.
 *
 * @typedef {import('./PlannerTypes').PlannerDate | number} PlannerPropDate
 */

export default {
    name: 'Planner',
    components: { AbsenceNav, Card, CardBody, DateRangeInput, Modal },
    props: {
        start: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
        end: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
        year: {
            /** @type { import('vue').PropType<number | null> } */
            type: Number,
            required: true,
        },
        month: {
            /** @type { import('vue').PropType<number | null> } */
            type: Number,
            required: true,
        },
        months: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Monatsliste.
             */
            default: () => [],
        },
        years: {
            /** @type {import('vue').PropType<number[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Jahresliste.
             */
            default: () => [],
        },
        now: {
            /** @type {import('vue').PropType<string | Date | null>} */
            type: [String, Date],
            default: null,
        },
        holidays: {
            type: Object,
            /**
             * Liefert als Standardwert eine leere Übersicht der Feiertage.
             */
            default: () => ({}),
        },
        days: {
            /** @type {import('vue').PropType<Record<string | number, import('./PlannerTypes').PlannerDay>>} */
            type: Object,
            /**
             * Liefert als Standardwert eine leere Tagesübersicht.
             */
            default: () => ({}),
        },
        sectionConfig: {
            /** @type {import('vue').PropType<import('./PlannerTypes').PlannerOpenSections | null>} */
            type: Object,
            default: null,
        },
        pinList: {
            /** @type {import('vue').PropType<Array<number | string>>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste angehefteter Einträge.
             */
            default: () => [],
        },
        pastorPinList: {
            /** @type {import('vue').PropType<Array<number | string> | null>} */
            type: Array,
            default: null,
        },
        pools: {
            /** @type {import('vue').PropType<import('./PlannerTypes').PlannerPool[]>} */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Poolliste.
             */
            default: () => [],
        },
        /** Pools, für die das aktuelle Konto einen Bestatterexport anfordern darf. */
        exportPools: {
            /** @type {import('vue').PropType<Array<{ id: number, name: string }>>} */
            type: Array,
            /** Liefert standardmäßig keine auswählbaren Pools. */
            default: () => [],
        },
        /** Gemeinden mit sichtbaren Pfarrpersonen für den Bestatterexport. */
        exportCities: {
            /** @type {import('vue').PropType<Array<{ id: number, name: string }>>} */
            type: Array,
            /** Liefert standardmäßig keine auswählbaren Gemeinden. */
            default: () => [],
        },
        /** Voreingestellter Zeitraum des Bestatterexports. */
        exportDefaults: {
            /** @type {import('vue').PropType<{ from: string, to: string }>} */
            type: Object,
            /** Liefert einen leeren Zeitraum, wenn keine Exportvorgabe gesetzt ist. */
            default: () => ({ from: '', to: '' }),
        },
    },
    data() {
        const self = /** @type {PlannerDataMethods} */ (/** @type {unknown} */ (this))
        /** @type {import('./PlannerTypes').PlannerOpenSections} */
        const mask = {
            'Eigenes Konto': true,
        }
        mask[self.pastorPluralLabel()] = true
        mask['Mitarbeitende'] = true
        const pageProps = /** @type {{ currentUser: { data: { isPastor: boolean } } }} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            /** @type {import('./PlannerTypes').PlannerSectionUsers} */
            users: {},
            /** @type {import('./PlannerTypes').PlannerUser[]} */
            plannerUsers: [],
            /** @type {import('./PlannerTypes').PlannerUserDays} */
            userDays: {},
            loadingUsers: true,
            /** @type {Record<string | number, boolean>} */
            loadingUserDays: {},
            /** @type {string[]} */
            sections: [],
            openSections: self.normalizeOpenSections(this.sectionConfig, mask),
            pinnedUsers: this.pinList || [],
            pinnedPastors: this.pastorPinList === null ? null : this.pastorPinList || [],
            /** @type {import('./PlannerTypes').PlannerUser[]} */
            toggleableUsers: [],
            isPastor: pageProps.currentUser.data.isPastor,
            /** @type {import('./PlannerTypes').PlannerDrafts} */
            draftAbsenceRanges: {},
            draftAbsenceRangeFormatted: '',
            /** @type {import('./PlannerTypes').PlannerDrafts} */
            draftPoolmasterRanges: {},
            /** @type {import('./PlannerTypes').PlannerSelectedPools} */
            selectedPoolIds: {},
            /** @type {number | string | null} */
            activeAbsenceCreateUserId: null,
            /** @type {number | string | null} */
            activePoolmasterCreateUserId: null,
        }
    },
    computed: {
        exportScopeOptions() {
            return [
                ...this.exportPools.map((pool) => ({
                    value: `pool:${pool.id}`,
                    label: `Pool: ${pool.name}`,
                })),
                ...this.exportCities.map((city) => ({
                    value: `city:${city.id}`,
                    label: `Gemeinde: ${city.name}`,
                })),
            ]
        },
        pageTitle() {
            return 'Urlaubsplaner ' + this.formatPlannerDate(this.start, 'LLLL yyyy')
        },
        /**
         * Eindeutige Kalendertage der Kopfzeile.
         *
         * @returns {Array<import('./PlannerTypes').PlannerDay & { key: string, weekdayShort: string, dayOfMonth: string }>} Kalendertage.
         */
        calendarDays() {
            return Object.values(this.days || {})
                .filter(
                    (day) => day && typeof day === 'object' && day.date && day.day !== undefined,
                )
                .reduce((days, day) => {
                    if (days.find((existingDay) => existingDay.day === day.day)) return days
                    days.push({
                        ...day,
                        key: `day-${day.day}`,
                        weekdayShort: this.formatPlannerDate(day.date, 'ccc'),
                        dayOfMonth: this.formatPlannerDate(day.date, 'dd'),
                    })
                    return days
                }, /** @type {Array<import('./PlannerTypes').PlannerDay & { key: string, weekdayShort: string, dayOfMonth: string }>} */ ([]))
        },
        sectionColumnCount() {
            return this.calendarDays.length + 1
        },
        skeletonRowCount() {
            return 6
        },
        plannerVisibilityUsers() {
            return this.toggleableUsers.filter(Boolean)
        },
        /**
         * Group visibility controls by pastor and employee category.
         *
         * @returns {Array<{label: string, users: import('./PlannerTypes').PlannerUser[]}>} Visibility groups.
         */
        plannerVisibilitySections() {
            const pastorLabel = this.pastorPluralLabel()
            const pastors = this.plannerVisibilityUsers.filter((user) => user.isPastor)
            const employees = this.plannerVisibilityUsers.filter((user) => !user.isPastor)
            const groupablePools = pastors
                .flatMap((user) => user.pools || [])
                .filter((pool) => pool.groupable)
                .reduce((pools, pool) => {
                    if (!pools.some((existingPool) => existingPool.id === pool.id)) {
                        pools.push(pool)
                    }
                    return pools
                }, /** @type {import('./PlannerTypes').PlannerPool[]} */ ([]))
                .sort((a, b) => (a.name < b.name ? -1 : 1))

            /** @type {Set<number | string>} */
            const assignedPastorIds = new Set()
            /** @type {Array<{label: string, users: import('./PlannerTypes').PlannerUser[]}>} */
            const sections = []
            groupablePools.forEach((pool) => {
                const users = pastors.filter(
                    (user) =>
                        !assignedPastorIds.has(user.id) &&
                        (user.pools || []).some((userPool) => userPool.id === pool.id),
                )
                users.forEach((user) => assignedPastorIds.add(user.id))
                if (users.length) {
                    sections.push({ label: `${pastorLabel} ${pool.name}`, users })
                }
            })

            const ungroupedPastors = pastors.filter((user) => !assignedPastorIds.has(user.id))
            if (ungroupedPastors.length) {
                sections.push({ label: pastorLabel, users: ungroupedPastors })
            }
            if (employees.length) {
                sections.push({ label: 'Mitarbeitende', users: employees })
            }

            return sections
        },
        activeToggleableUsersCount() {
            return this.plannerVisibilityUsers.filter((user) => user.pinned).length
        },
        activeAbsenceCreateUser() {
            return this.findUserById(this.activeAbsenceCreateUserId)
        },
        activePoolmasterCreateUser() {
            return this.findUserById(this.activePoolmasterCreateUserId)
        },
    },
    mounted() {
        this.loadPlanner()
    },
    methods: {
        /**
         * Return the configured plural label for pastors.
         *
         * @returns {string} Localized plural label.
         */
        pastorPluralLabel() {
            const labels = /** @type {{ pastor: string }} */ (
                /** @type {unknown} */ (this.$page.props.labels)
            )
            const label = labels.pastor

            return label.endsWith(':in') ? label + 'nen' : label + ':innen'
        },
        /**
         * Normalisiert einen Planer-Datumswert auf die Zeitzone Europe/Berlin.
         *
         * @param {PlannerPropDate} value Datumswert.
         * @returns {import('luxon').DateTime | null} Normalisiertes Datum oder null.
         */
        plannerDateTime(value) {
            if (!value) return null
            if (DateTime.isDateTime(value)) {
                return value.setZone('Europe/Berlin').setLocale('de')
            }
            if (typeof value === 'string') {
                const iso = DateTime.fromISO(value, { setZone: true })
                if (iso.isValid) {
                    return iso.setZone('Europe/Berlin').setLocale('de')
                }
            }

            const fallback = window.moment(value)
            if (!fallback.isValid()) return null

            return DateTime.fromJSDate(fallback.toDate()).setZone('Europe/Berlin').setLocale('de')
        },
        /**
         * Formatiert einen Planer-Datumswert.
         *
         * @param {PlannerPropDate} value Datumswert.
         * @param {string} format Luxon-Format.
         * @returns {string} Formatiertes Datum oder ein leerer String.
         */
        formatPlannerDate(value, format) {
            const plannerDate = this.plannerDateTime(value)
            return plannerDate ? plannerDate.toFormat(format) : ''
        },
        /**
         * Liefert den ISO-Wochentag eines Datumswerts.
         *
         * @param {PlannerPropDate} value Datumswert.
         * @returns {number | null} Wochentag (1–7) oder null.
         */
        plannerIsoWeekday(value) {
            return this.plannerDateTime(value)?.weekday || null
        },
        /**
         * Vereinigt gespeicherte Abschnittseinstellungen mit den Standardwerten.
         *
         * @param {import('./PlannerTypes').PlannerOpenSections | null | undefined} sectionConfig Gespeicherte Einstellungen.
         * @param {import('./PlannerTypes').PlannerOpenSections} defaults Standardwerte.
         * @returns {import('./PlannerTypes').PlannerOpenSections} Zusammengeführte Einstellungen.
         */
        normalizeOpenSections(sectionConfig, defaults) {
            return {
                ...defaults,
                ...(sectionConfig || {}),
            }
        },
        defaultPlannerRange() {
            const firstDay = this.calendarDays[0]?.date ?? this.start
            const fallback = this.plannerDateTime(firstDay)

            return fallback ? [fallback.toJSDate(), fallback.toJSDate()] : []
        },
        /**
         * Liefert die Pools einer Person.
         *
         * @param {import('./PlannerTypes').PlannerUser | null | undefined} user Person.
         * @returns {import('./PlannerTypes').PlannerPool[]} Pools der Person.
         */
        availablePools(user) {
            return user?.pools ?? []
        },
        /**
         * Sucht eine Person anhand ihrer Kennung.
         *
         * @param {number | string | null} userId Kennung der Person.
         * @returns {import('./PlannerTypes').PlannerUser | null} Gefundene Person oder null.
         */
        findUserById(userId) {
            if (!userId) return null

            return (
                Object.values(this.users)
                    .flat()
                    .find((user) => Number(user.id) === Number(userId)) || null
            )
        },
        closeCreateModals() {
            this.activeAbsenceCreateUserId = null
            this.activePoolmasterCreateUserId = null
        },
        /**
         * Öffnet den Dialog zum Anlegen einer Abwesenheit.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        openAbsenceCreateModal(user) {
            this.draftAbsenceRange(user)
            this.activePoolmasterCreateUserId = null
            this.activeAbsenceCreateUserId = user.id
        },
        /**
         * Öffnet den Dialog zum Anlegen eines Poolmaster-Einsatzes.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        openPoolmasterCreateModal(user) {
            this.draftPoolmasterRange(user)
            this.selectedPoolId(user)
            this.activeAbsenceCreateUserId = null
            this.activePoolmasterCreateUserId = user.id
        },
        /**
         * Liefert den Entwurf eines Abwesenheitszeitraums.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {import('./PlannerTypes').PlannerRange} Zeitraum des Entwurfs.
         */
        draftAbsenceRange(user) {
            const existing = this.draftAbsenceRanges[user.id]
            if (existing) return existing

            const range = this.defaultPlannerRange()
            this.draftAbsenceRanges[user.id] = range
            return range
        },
        /**
         * Speichert den Entwurf eines Abwesenheitszeitraums.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @param {import('./PlannerTypes').PlannerRange} range Zeitraum des Entwurfs.
         * @returns {void}
         */
        setDraftAbsenceRange(user, range) {
            this.draftAbsenceRanges[user.id] = range
        },
        /**
         * Liefert den Entwurf eines Poolmaster-Zeitraums.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {import('./PlannerTypes').PlannerRange} Zeitraum des Entwurfs.
         */
        draftPoolmasterRange(user) {
            const existing = this.draftPoolmasterRanges[user.id]
            if (existing) return existing

            const range = this.defaultPlannerRange()
            this.draftPoolmasterRanges[user.id] = range
            return range
        },
        /**
         * Speichert den Entwurf eines Poolmaster-Zeitraums.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @param {import('./PlannerTypes').PlannerRange} range Zeitraum des Entwurfs.
         * @returns {void}
         */
        setDraftPoolmasterRange(user, range) {
            this.draftPoolmasterRanges[user.id] = range
        },
        /**
         * Liefert den für eine Person gewählten Pool.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {number | string} Kennung des gewählten Pools.
         */
        selectedPoolId(user) {
            const existing = this.selectedPoolIds[user.id]
            if (existing) return existing

            const poolId = this.availablePools(user)[0]?.id ?? ''
            this.selectedPoolIds[user.id] = poolId
            return poolId
        },
        /**
         * Speichert den für eine Person gewählten Pool.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @param {Event} event Änderungsereignis der Pool-Auswahl.
         * @returns {void}
         */
        setSelectedPoolId(user, event) {
            const target = /** @type {HTMLSelectElement | null} */ (event.target)
            this.selectedPoolIds[user.id] = Number(target?.value)
        },
        /**
         * Erzeugt die Nutzdaten für eine neue Abwesenheit.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @param {import('./PlannerTypes').PlannerDate} from Beginn.
         * @param {import('./PlannerTypes').PlannerDate} to Ende.
         * @returns {Record<string, import('@inertiajs/core').FormDataConvertible>} Nutzdaten der Anfrage.
         */
        createAbsencePayload(user, from, to) {
            return /** @type {Record<string, import('@inertiajs/core').FormDataConvertible>} */ ({
                user_id: user.id,
                reason: 'Urlaub',
                from: serializePlannerDateToUtc(from),
                to: serializePlannerDateToUtc(to, { endOfDay: true }),
            })
        },
        /**
         * Sendet eine neue Abwesenheit an das Backend.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @param {import('./PlannerTypes').PlannerDate} from Beginn.
         * @param {import('./PlannerTypes').PlannerDate} to Ende.
         * @returns {void}
         */
        submitNewAbsence(user, from, to) {
            this.$inertia.post(
                window.route('absence.store'),
                this.createAbsencePayload(user, from, to),
            )
        },
        /**
         * Legt eine Abwesenheit für den aktuellen Entwurfszeitraum an.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        createAbsenceForRange(user) {
            const range = this.draftAbsenceRange(user)
            if (!range?.[0] || !range?.[1]) return

            this.closeCreateModals()
            this.submitNewAbsence(user, range[0], range[1])
        },
        /**
         * Legt einen Poolmaster-Einsatz für den aktuellen Entwurfszeitraum an.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        createPoolmasterForRange(user) {
            const range = this.draftPoolmasterRange(user)
            const poolId = this.selectedPoolId(user)
            if (!range?.[0] || !range?.[1] || !poolId) return

            this.$inertia.post(
                window.route('admin.poolmasters.store'),
                {
                    user_id: user.id,
                    pool_id: poolId,
                    start: serializePlannerDateToBerlinDateString(range[0]),
                    end: serializePlannerDateToBerlinDateString(range[1]),
                },
                {
                    preserveState: true,
                    preserveScroll: true,
                    /**
                     * Schließt die Dialoge nach erfolgreichem Speichern und lädt die Benutzertage neu.
                     */
                    onSuccess: () => {
                        this.closeCreateModals()
                        this.reloadUserDays(user)
                    },
                },
            )
        },
        async loadPlanner() {
            const response = await window.axios.get(window.route('planner.users'))
            /** @type {import('./PlannerTypes').PlannerUser[]} */
            const plannerUsers = response.data
            this.plannerUsers = plannerUsers
            this.users = this.sortUsers(plannerUsers)
            this.loadingUsers = false

            plannerUsers.forEach((user) => {
                this.reloadUserDays(user)
            })
        },
        /**
         * Lädt die Tagesdaten einer Person neu.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        reloadUserDays(user) {
            if (!user?.id) return

            this.loadingUserDays[user.id] = true
            window.axios
                .get(
                    window.route('planner.days', {
                        user: user.id,
                        date: this.formatPlannerDate(this.start, 'yyyy-MM'),
                    }),
                )
                .then((userResponse) => {
                    this.userDays[user.id] = userResponse.data
                })
                .finally(() => {
                    delete this.loadingUserDays[user.id]
                })
        },
        /**
         * Liefert den sortierfreundlichen Anzeigenamen einer Person.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @returns {string} Anzeigename.
         */
        formatUserName(user) {
            if (user.first_name && user.last_name) {
                return `${user.last_name}, ${user.first_name}`
            }

            return user.name ?? ''
        },
        /**
         * Erzeugt einen stabilen Schlüssel für eine Planerzeile.
         *
         * @param {string} category Abschnitt der Planerzeile.
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @returns {string} Zeilenschlüssel.
         */
        userRowKey(category, user) {
            return `${category}-${user.id}-${this.openSections[category] ? 'open' : 'closed'}`
        },
        /**
         * Speichert eine Planereinstellung beim Benutzerkonto.
         *
         * @param {string} key Einstellungskennung.
         * @param {unknown} value Neuer Wert.
         * @returns {void}
         */
        persistPlannerSetting(key, value) {
            const currentUser = /** @type {{ data: { id: number | string } }} */ (
                /** @type {unknown} */ (this.$page.props.currentUser)
            )
            window.axios.post(
                window.route('setting.set', {
                    user: currentUser.data.id,
                    key: key,
                }),
                {
                    value: value,
                },
            )
        },
        /**
         * Liefert die CSS-Klassen einer Kalenderzelle.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {string} CSS-Klassen.
         */
        dayClass(user, day) {
            const prefix = user.canEdit ? 'editable ' : ''
            if (this.plannerIsoWeekday(day.date) === 7) return prefix + 'sunday'
            if (day.holiday) return prefix + 'vacation'
            return prefix + 'day'
        },
        /**
         * Liefert die CSS-Klassen eines Tages in der Kopfzeile.
         *
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {string} CSS-Klassen.
         */
        headerDayClass(day) {
            let classes = 'day'
            if (day.holiday) classes += ' vacation'
            if (this.plannerIsoWeekday(day.date) === 7) classes += ' sunday-header'
            return classes
        },
        /**
         * Prüft, ob eine Zelle bearbeitet werden darf.
         *
         * @param {import('./PlannerTypes').PlannerUser | null | undefined} user Person.
         * @param {import('./PlannerTypes').PlannerAbsence | null | undefined} absence Abwesenheit.
         * @returns {boolean} Ob die Zelle bearbeitbar ist.
         */
        canEditCell(user, absence) {
            return !!(user?.canEdit || absence?.canEdit)
        },
        /**
         * Prüft, ob an einem Tag eine neue Abwesenheit angelegt werden darf.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {boolean} Ob eine Abwesenheit angelegt werden darf.
         */
        canCreateAbsenceOnDay(user, day) {
            const userDay = this.getUserDay(user, day)
            return !!(user.canEdit && userDay && !userDay.duration && !userDay.busy)
        },
        /**
         * Prüft, ob eine Zelle angeklickt werden kann.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {boolean} Ob die Zelle anklickbar ist.
         */
        isCellClickable(user, day) {
            const userDay = this.getUserDay(user, day)
            if (userDay?.duration) {
                return this.canEditCell(user, userDay.absence)
            }

            return this.canCreateAbsenceOnDay(user, day)
        },
        /**
         * Liefert die CSS-Klassen einer Planerzelle.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {string} CSS-Klassen.
         */
        cellClass(user, day) {
            const userDay = this.getUserDay(user, day)
            if (userDay?.duration) {
                return (
                    this.absenceClass(user, day) +
                    (this.isCellClickable(user, day) ? ' is-clickable' : ' is-static')
                )
            }

            let classes = this.dayClass(user, day)
            if (this.plannerIsoWeekday(day.date) === 7 && userDay?.busy) {
                classes += ' sunday-busy'
            } else if (day.holiday && userDay?.busy) {
                classes += ' vacation-busy'
            } else if (userDay?.busy) {
                classes += ' busy-day'
            }
            classes += this.isCellClickable(user, day) ? ' is-clickable' : ' is-static'

            return classes
        },
        /**
         * Liefert den Tooltip einer Planerzelle.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {string} Tooltip-Text.
         */
        cellTitle(user, day) {
            const userDay = this.getUserDay(user, day)
            if (userDay?.duration && userDay.absence) {
                return this.absenceTitle(user, userDay.absence)
            }

            if (userDay?.busy) {
                return 'An diesem Tag ist bereits ein Gottesdienst eingetragen.'
            }

            if (this.canCreateAbsenceOnDay(user, day)) {
                return 'Klicken, um einen neuen Abwesenheitseintrag anzulegen.'
            }

            if (!user.canEdit) {
                return 'Für diese Person dürfen Sie an diesem Tag keinen Abwesenheitseintrag anlegen.'
            }

            return 'An diesem Tag kann kein neuer Abwesenheitseintrag angelegt werden.'
        },
        /**
         * Prüft, ob der Abwesenheitsgrund in der Zelle angezeigt wird.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {boolean} Ob der Grund angezeigt wird.
         */
        showAbsenceReason(user, day) {
            const absence = this.getUserDay(user, day)?.absence
            return !!(absence && (user.canEdit || absence.canEdit || absence.replacing))
        },
        /**
         * Öffnet die Bearbeitung der Zelle oder legt eine neue Abwesenheit an.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @param {import('./PlannerTypes').PlannerAbsence | null | undefined} absence Abwesenheit.
         * @returns {void}
         */
        edit(user, day, absence) {
            if (!this.canEditCell(user, absence)) return

            if (absence) {
                if (absence.poolmaster_id) {
                    if (!absence.canEdit) return
                    this.$inertia.visit(
                        window.route('admin.poolmaster.edit', { modelId: absence.poolmaster_id }),
                    )
                    return
                }

                this.$inertia.visit(window.route('absence.edit', { absence: absence.id }))
                return
            }

            if (!this.canCreateAbsenceOnDay(user, day)) return

            this.submitNewAbsence(user, day.date, day.date)
        },
        /**
         * Liefert die CSS-Klassen einer Abwesenheitszelle.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {string} CSS-Klassen.
         */
        absenceClass(user, day) {
            const absence = this.getUserDay(user, day)?.absence
            if (!absence) return this.dayClass(user, day)
            const absenceStatus = ' ' + this.absenceStatusClass(absence)
            let editable = ' not-editable'
            if (user.canEdit || absence.canEdit) editable = ' editable'
            if (absence.sick_days && (absence.canEdit || user.canEdit)) editable = ' sick editable'
            if (absence.poolmaster) return 'poolmaster' + editable
            if (absence.replacing) return 'replacing' + editable
            return 'absent' + absenceStatus + editable
        },
        /**
         * Return a stable visual status for an absence, including legacy/null values.
         *
         * @param {import('./PlannerTypes').PlannerAbsence | null | undefined} absence Absence data from the planner API.
         * @returns {string} CSS class for the approval state.
         */
        absenceStatusClass(absence) {
            return [2, 11].includes(Number(absence?.workflow_status))
                ? 'absence-status-approved'
                : 'absence-status-unapproved'
        },
        /**
         * Liefert den Tooltip für eine Abwesenheit.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerAbsence} absence Abwesenheit.
         * @returns {string} Tooltip-Text.
         */
        absenceTitle(user, absence) {
            if (!user.canEdit && !absence.canEdit && !absence.replacing) {
                return (
                    (absence.user?.name ?? '') +
                    ' (' +
                    this.formatPlannerDate(absence.from ?? null, 'dd.MM.yyyy') +
                    ' - ' +
                    this.formatPlannerDate(absence.to ?? null, 'dd.MM.yyyy') +
                    ')'
                )
            }

            let statusText = ''
            let replacementText = ''
            if (absence.workflow_status === 0) statusText = ' Status: Warte auf Überprüfung. '
            if (absence.workflow_status === 1) statusText = ' Status: Warte auf Genehmigung. '
            if (absence.workflow_status === 10) statusText = ' Status: Warte auf Genehmigung. '
            if (!absence.poolmaster && absence.replacementText) {
                replacementText = 'V: ' + absence.replacementText
            }

            return (
                (absence.reason ?? '') +
                ' (' +
                this.formatPlannerDate(absence.from ?? null, 'dd.MM.yyyy') +
                ' - ' +
                this.formatPlannerDate(absence.to ?? null, 'dd.MM.yyyy') +
                ') ' +
                replacementText +
                statusText +
                (user.canEdit ? ' --> Klicken, um zu bearbeiten' : '')
            )
        },
        /**
         * Liefert die Spaltenbreite einer Planerzelle.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @param {import('./PlannerTypes').PlannerDay} day Kalendertag.
         * @returns {number | string} Anzahl der überspannten Spalten.
         */
        colspan(user, day) {
            if (undefined === this.userDays[user.id]) return this.calendarDays.length
            return this.userDays[user.id]?.[day.day]?.duration || 1
        },
        /**
         * Sort visible users into the planner sections, including configured pool groups.
         *
         * @param {import('./PlannerTypes').PlannerUser[]} users Users returned by the planner endpoint.
         * @returns {import('./PlannerTypes').PlannerSectionUsers} Users grouped by section label.
         */
        sortUsers(users) {
            /** @type {import('./PlannerTypes').PlannerSectionUsers} */
            const sortedUsers = {}
            /** @type {Array<number | string>} */
            const usedIds = []
            /** @type {import('./PlannerTypes').PlannerUser[]} */
            const allToggleableUsers = []
            const pageProps =
                /** @type {{ currentUser: { data: { id: number | string, isPastor: boolean } } }} */ (
                    /** @type {unknown} */ (this.$page.props)
                )

            this.sections = []
            this.toggleableUsers = []

            users.forEach((user) => {
                if (user.id === pageProps.currentUser.data.id) {
                    sortedUsers['Eigenes Konto'] = []
                    this.sections.push('Eigenes Konto')
                    sortedUsers['Eigenes Konto'].push(user)
                    usedIds.push(user.id)
                }
            })

            {
                const groupablePools = users
                    .filter((user) => user.isPastor)
                    .flatMap((user) => user.pools || [])
                    .filter((pool) => pool.groupable)
                    .reduce((pools, pool) => {
                        if (!pools.some((existingPool) => existingPool.id === pool.id)) {
                            pools.push(pool)
                        }
                        return pools
                    }, /** @type {import('./PlannerTypes').PlannerPool[]} */ ([]))
                    .sort((a, b) => (a.name < b.name ? -1 : 1))

                const pastorSection = this.pastorPluralLabel()
                const groupedPastors =
                    /** @type {Map<number | string, { label: string, users: import('./PlannerTypes').PlannerUser[] }>} */ (
                        new Map(
                            groupablePools.map((pool) => [
                                pool.id,
                                {
                                    label: `${pastorSection} ${pool.name}`,
                                    users: [],
                                },
                            ]),
                        )
                    )
                /** @type {import('./PlannerTypes').PlannerUser[]} */
                const ungroupedPastors = []
                users.forEach((user) => {
                    if (usedIds.includes(user.id)) return
                    if (user.isPastor) {
                        user.pinned =
                            this.pinnedPastors === null ||
                            this.pinnedPastors.includes(String(user.id)) ||
                            this.pinnedPastors.includes(user.id)
                        allToggleableUsers.push(user)
                        if (user.pinned) {
                            const userPools = groupablePools.filter((pool) =>
                                (user.pools || []).some((userPool) => userPool.id === pool.id),
                            )
                            if (userPools.length) {
                                userPools.forEach((pool) => {
                                    const group = groupedPastors.get(pool.id)
                                    if (group) group.users.push(user)
                                })
                            } else {
                                ungroupedPastors.push(user)
                            }
                            usedIds.push(user.id)
                        }
                    }
                })

                groupedPastors.forEach(({ label, users: groupedUsers }) => {
                    if (!groupedUsers.length) return

                    sortedUsers[label] = groupedUsers
                    this.sections.push(label)
                    this.openSections[label] = this.openSections[label] ?? true
                })
                if (ungroupedPastors.length) {
                    sortedUsers[pastorSection] = ungroupedPastors
                    this.sections.push(pastorSection)
                }
                sortedUsers['Mitarbeitende'] = []
                users.forEach((user) => {
                    if (usedIds.includes(user.id)) return
                    if (user.isPastor) return
                    if (!user.show_absences_with_services) {
                        user.pinned =
                            this.pinnedUsers.includes(String(user.id)) ||
                            this.pinnedUsers.includes(user.id)
                        allToggleableUsers.push(user)
                    }
                    if (user.show_absences_with_services || user.pinned) {
                        user.pinned = true
                        const mitarbeitende =
                            /** @type {import('./PlannerTypes').PlannerUser[]} */ (
                                sortedUsers['Mitarbeitende']
                            )
                        mitarbeitende.push(user)
                        usedIds.push(user.id)
                    }
                })
            }

            if (!pageProps.currentUser.data.isPastor) {
                users.forEach((user) => {
                    if (usedIds.includes(user.id)) return
                    if (user.isPastor) return
                    user.pinned = true
                    const mitarbeitende = /** @type {import('./PlannerTypes').PlannerUser[]} */ (
                        sortedUsers['Mitarbeitende']
                    )
                    mitarbeitende.push(user)
                })
            }

            if (sortedUsers['Mitarbeitende'].length) {
                this.sections.push('Mitarbeitende')
            } else {
                delete sortedUsers['Mitarbeitende']
            }

            this.toggleableUsers = allToggleableUsers.sort((a, b) =>
                (a.sortName ?? '') < (b.sortName ?? '') ? -1 : 1,
            )

            return sortedUsers
        },
        /**
         * Schaltet einen Planer-Abschnitt auf und speichert den Zustand.
         *
         * @param {string} category Abschnittskennung.
         * @returns {void}
         */
        toggleRow(category) {
            this.openSections[category] = !this.openSections[category]
            this.persistPlannerSetting('planner_open_sections', this.openSections)
        },
        /**
         * Heftet eine Person im Planer an oder löst die Markierung.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Betroffene Person.
         * @returns {void}
         */
        togglePinned(user) {
            user.pinned = !user.pinned
            const settingKey = user.isPastor ? 'planner_pinned_pastors' : 'planner_pinned_users'
            if (user.isPastor) {
                this.pinnedPastors =
                    this.pinnedPastors ||
                    this.toggleableUsers
                        .filter((toggleableUser) => toggleableUser.isPastor)
                        .map((pastor) => pastor.id)
                this.pinnedPastors = user.pinned
                    ? [...new Set([...this.pinnedPastors, user.id])]
                    : this.pinnedPastors.filter((id) => String(id) !== String(user.id))
            } else {
                this.pinnedUsers = user.pinned
                    ? [...new Set([...this.pinnedUsers, user.id])]
                    : this.pinnedUsers.filter((id) => String(id) !== String(user.id))
            }

            this.users = this.sortUsers(this.plannerUsers)
            this.persistPlannerSetting(
                settingKey,
                user.isPastor ? this.pinnedPastors : this.pinnedUsers,
            )
        },
        /**
         * Liefert den Tageseintrag einer Person.
         *
         * @param {import('./PlannerTypes').PlannerUser | null | undefined} user Person.
         * @param {import('./PlannerTypes').PlannerDay | null | undefined} day Kalendertag.
         * @returns {import('./PlannerTypes').PlannerUserDay | null} Tageseintrag oder null.
         */
        getUserDay(user, day) {
            if (!user || !day) return null
            return this.userDays?.[user.id]?.[day.day] || null
        },
        /**
         * Prüft, ob die Tagesdaten einer Person noch geladen werden.
         *
         * @param {import('./PlannerTypes').PlannerUser} user Person.
         * @returns {boolean} Ob die Tagesdaten geladen werden.
         */
        isUserDaysLoading(user) {
            return !!this.loadingUserDays[user.id]
        },
    },
}
</script>

<style scoped lang="scss">
@use '../../../sass/theme' as theme;

.planner-card {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    min-width: 0;
    border: 0;
    box-shadow: var(--bs-box-shadow-sm);
}

.planner-page {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    min-height: 0;
    min-width: 0;
}

.planner-card-body {
    display: flex;
    flex: 1 1 auto;
    min-height: 0;
    min-width: 0;
}

.planner-skeleton-row .planner-sticky-column {
    background: var(--bs-white);
}

.planner-skeleton {
    background: linear-gradient(90deg, #edf1f4 25%, #f8f9fa 37%, #edf1f4 63%);
    background-size: 400% 100%;
    animation: planner-skeleton-shimmer 1.4s ease infinite;
    border-radius: 0.25rem;
}

.planner-skeleton-name {
    height: 1rem;
    width: 75%;
    margin: 0.15rem 0;
}

.planner-skeleton-cell {
    height: 1.1rem;
    width: 100%;
}

.planner-skeleton-button {
    display: inline-block;
    height: 1.45rem;
    width: 1.75rem;
    margin-left: 0.25rem;
}

.planner-topbar-actions {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.planner-visibility-dropdown {
    min-width: 18rem;
    max-height: min(70vh, 30rem);
    overflow-y: auto;
}

.planner-visibility-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 1rem;
}

.planner-visibility-name {
    white-space: normal;
}

.planner-visibility-item .badge.bg-success,
.planner-visibility-item .badge.bg-success.text-dark {
    color: var(--bs-dark) !important;
}

@keyframes planner-skeleton-shimmer {
    0% {
        background-position: 100% 50%;
    }
    100% {
        background-position: 0 50%;
    }
}

.tbl-absences {
    flex: 1 1 auto;
    min-height: 0;
    min-width: 0;
    height: 100%;
    overflow-x: auto;
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
}

.absence-planner-table {
    min-width: max-content;
}

.absence-planner-table th,
.absence-planner-table td {
    padding: 0.2rem;
    vertical-align: middle;
}

.planner-sticky-column {
    position: sticky;
    left: 0;
    z-index: 2;
    background: var(--bs-white);
}

.absence-planner-table thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    background: var(--bs-light);
}

.absence-planner-table thead .planner-sticky-column {
    z-index: 4;
    background: var(--bs-light);
}

.planner-name-header,
.absence-planner-table th.user-name {
    min-width: 16rem;
    max-width: 16rem;
    padding: 0.5rem 0.75rem;
}

.planner-user-label {
    font-size: 0.9rem;
    font-weight: 600;
    line-height: 1.25;
}

.cell-hitarea {
    display: block;
    min-height: 1.5rem;
    width: 100%;
    height: 100%;
}

.planner-user-actions .btn {
    white-space: nowrap;
}

.absence-planner-table .cal-cell {
    font-size: 0.72rem;
    width: 2.5rem;
    min-width: 2.5rem;
    max-width: 2.5rem;
    overflow: hidden;
}

.planner-row-compact .cal-cell {
    height: 2.6rem;
    max-height: 2.6rem;
}

.planner-row-compact .absence {
    display: block;
    max-height: 2.2rem;
    overflow: hidden;
    line-height: 1.05;
}

.planner-row-compact .absence strong,
.planner-row-compact .absence span,
.planner-row-compact .absence small {
    display: inline;
}

.planner-day-header {
    font-weight: 500;
}

.absence-planner-table thead .planner-day-header.sunday-header {
    color: var(--bs-danger) !important;
}

.category-header,
.category-header th {
    cursor: pointer;
}

.category-header th {
    background: tint-color(theme.theme-color('secondary'), 88%);
    font-weight: 600;
}

.absent {
    background-color: theme.elkw-color('orange');
}

.absence-planner-table .cal-cell.absent {
    background-color: theme.elkw-color('orange');
    border-right-color: theme.elkw-color('orange');
}

.absence-planner-table .cal-cell.absent.absence-status-unapproved {
    background-color: #ffe69c !important;
    border-right-color: #ffda6a !important;
}

.replacing {
    background-color: theme.elkw-color('hellblau');
}

.poolmaster {
    background-color: theme.elkw-color('dunkelblau');
    color: white;
}

.absence-planner-table tbody .cal-cell.sunday {
    background-color: rgba(var(--bs-danger-rgb), 0.12) !important;
    color: var(--bs-danger) !important;
}

.absence-planner-table tbody .cal-cell.sunday.sunday-busy {
    background-color: rgba(var(--bs-danger-rgb), 0.22) !important;
}

.absence-planner-table tbody .cal-cell.busy-day {
    background-color: rgba(var(--bs-primary-rgb), 0.1) !important;
    color: var(--bs-primary) !important;
}

.vacation {
    background-color: rgba(25, 135, 84, 0.1);
    color: var(--bs-success-text-emphasis, var(--bs-success));
}

.absence-planner-table tbody .cal-cell.vacation.vacation-busy {
    background-color: rgba(25, 135, 84, 0.18) !important;
    color: var(--bs-success-text-emphasis, var(--bs-success)) !important;
}

.sick.editable {
    background-color: tint-color(theme.elkw-color('dunkelrot'), 70%);
}

.sick.replacing {
    background-color: tint-color(theme.elkw-color('hellblau'), 50%);
}

.editable:hover {
    background-color: theme.theme-color('primary');
    color: white !important;
}

.day.editable:hover,
.sunday.editable:hover,
.vacation.editable:hover {
    background-color: theme.theme-color('success');
}

.absence-planner-table .cal-cell.is-clickable {
    cursor: pointer;
}

.absence-planner-table .cal-cell.is-static {
    cursor: default;
}

@media (max-width: 991.98px) {
    .tbl-absences {
        max-height: none;
    }

    .planner-name-header,
    .absence-planner-table th.user-name {
        min-width: 13rem;
        max-width: 13rem;
    }
}
</style>
