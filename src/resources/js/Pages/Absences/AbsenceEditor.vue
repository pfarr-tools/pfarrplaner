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
    <admin-layout title="Abwesenheit bearbeiten">
        <template #navbar-left>
            <NavButton
                v-if="role == 'editor'"
                type="primary"
                icon="mdi mdi-content-save"
                force-icon
                :disabled="form.processing"
                title="Abwesenheitseintrag speichern und zur Überprüfung absenden"
                @click="saveAbsence"
            >
                Zur Überprüfung absenden
            </NavButton>

            <SaveButton
                v-if="role == 'self-editor'"
                :disabled="form.processing"
                class="btn btn-primary"
                title="Abwesenheitseintrag speichern"
                @click="saveAbsence"
            />

            <NavButton
                v-if="role == 'admin'"
                type="success"
                icon="mdi mdi-check"
                force-icon
                @click="checkAndSave()"
            >
                Zur Genehmigung weiterleiten
            </NavButton>

            <NavButton
                v-if="role == 'approver'"
                type="success"
                icon="mdi mdi-check"
                force-icon
                @click="approveAndSave()"
            >
                Genehmigen
            </NavButton>

            <NavButton
                v-if="role == 'approver'"
                class="ms-1"
                type="warning"
                icon="mdi mdi-undo"
                force-icon
                @click="returnAndSave()"
            >
                Erneut überprüfen lassen
            </NavButton>

            <NavButton
                v-if="role == 'admin' || role == 'approver'"
                class="ms-1"
                type="danger"
                icon="mdi mdi-close-octagon"
                force-icon
                @click="rejectAbsence"
            >
                Ablehnen
            </NavButton>

            <button
                v-if="mayDelete"
                type="button"
                class="btn btn-danger ms-1"
                title="Abwesenheit löschen"
                @click.prevent="deleteAbsence"
            >
                <span class="mdi mdi-delete" />
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>

        <template #before-flash>
            <div
                v-if="typedForm().workflow_status < 10 && hasApprovalWorkflow"
                class="alert"
                :class="setApproved ? 'alert-success' : 'alert-danger'"
            >
                <CheckedProcessItem
                    :check="typedForm().workflow_status > 0"
                    :negative="needsCheckText(typedForm().user.vacation_admins, 'überprüft')"
                >
                    <template #positive>
                        Der Urlaubsantrag wurde
                        <span v-if="typedForm().checked_at">
                            am
                            {{ moment(typedForm().checked_at).locale('de').format('DD.MM.YYYY') }}
                            um {{ moment(typedForm().checked_at).locale('de').format('HH:mm') }} Uhr
                        </span>
                        <span v-if="typedForm().checked_by"
                            >von {{ typedForm().checked_by?.name }}</span
                        >
                        überprüft und zur Genehmigung weitergeleitet.
                    </template>
                </CheckedProcessItem>

                <div v-if="typedForm().admin_notes && role == 'approver'">
                    <div class="text-bold">Bemerkungen zur Überprüfung:</div>
                    <nl2br
                        class="text-small"
                        :text="typedForm().admin_notes"
                    />
                </div>

                <FormTextarea
                    v-if="typedForm().workflow_status == 0 && role == 'admin'"
                    v-model="typedForm().admin_notes"
                    name="admin_notes"
                    label="Bemerkungen zur Überprüfung"
                />

                <CheckedProcessItem
                    :check="typedForm().workflow_status > 1"
                    :negative="needsCheckText(typedForm().user.vacation_approvers, 'genehmigt')"
                >
                    <template #positive>
                        Der Urlaubsantrag wurde
                        <span v-if="typedForm().approved_at">
                            am
                            {{ moment(typedForm().approved_at).locale('de').format('DD.MM.YYYY') }}
                            um
                            {{ moment(typedForm().approved_at).locale('de').format('HH:mm') }} Uhr
                        </span>
                        <span v-if="typedForm().approved_by"
                            >von {{ typedForm().approved_by?.name }}</span
                        >
                        genehmigt.
                    </template>
                </CheckedProcessItem>

                <div v-if="role != 'approver' && typedForm().approver_notes">
                    <div class="text-bold">Bemerkungen zur Genehmigung:</div>
                    <nl2br
                        class="text-small"
                        :text="typedForm().approver_notes"
                    />
                </div>

                <FormTextarea
                    v-if="role == 'approver'"
                    v-model="typedForm().approver_notes"
                    label="Bemerkungen zur Genehmigung"
                    name="approver_notes"
                />
            </div>
        </template>

        <section class="card mb-3">
            <div class="card-header">
                <h2 class="h5 mb-0">Abwesenheit</h2>
            </div>
            <div class="card-body">
                <DateRangeInput
                    v-model="dateRange"
                    label="Zeitraum"
                    :disabled="!mayEdit"
                />

                <FormInput
                    :model-value="typedForm().reason ?? null"
                    label="Beschreibung"
                    help="Grund der Abwesenheit"
                    name="reason"
                    placeholder="z.B. Urlaub"
                    :disabled="!mayEdit"
                    @update:model-value="typedForm().reason = $event"
                />

                <FormCheck
                    v-model="typedForm().sick_days"
                    label="Es handelt sich um eine Krankmeldung"
                    name="sick_days"
                    :disabled="!mayEdit"
                />

                <FormTextarea
                    v-model="typedForm().internal_notes"
                    label="Interne Anmerkungen"
                    name="internal_notes"
                    :disabled="!mayEdit"
                />

                <div
                    v-if="role == 'self-editor'"
                    class="row"
                >
                    <div class="col-md-6">
                        <FormCheck
                            v-model="setApproved"
                            label="Von der zuständigen Stelle genehmigt"
                            :is-checked-item="true"
                        />
                    </div>

                    <div
                        v-if="setApproved"
                        class="col-md-6"
                    >
                        <FormDatePicker
                            :model-value="typedForm().approved_at ?? null"
                            label="Datum der Genehmigung"
                            :is-checked-item="true"
                            @update:model-value="typedForm().approved_at = $event"
                        />
                    </div>
                </div>
            </div>
        </section>

        <section
            v-if="typedForm().user.needs_replacement"
            class="card border-primary mb-3"
        >
            <div class="card-header bg-primary-subtle">
                <h2 class="h5 mb-1">Vertretung planen</h2>
                <p class="mb-0">
                    Wähle einen Vertretungspool oder eine einzelne Person. Die Auswahl gilt für den
                    jeweiligen Zeitraum.
                </p>
            </div>
            <div class="card-body">
                <div
                    v-for="(replacement, index) in typedForm().replacements"
                    :key="index"
                    class="border rounded p-3 mb-3"
                >
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="h6 mb-0">Vertretung {{ index + 1 }}</h3>
                        <button
                            type="button"
                            class="btn btn-outline-danger btn-sm"
                            :disabled="!mayEdit"
                            :aria-label="`Vertretung ${index + 1} entfernen`"
                            @click.prevent="deleteReplacement(index)"
                        >
                            <span class="mdi mdi-delete" />
                            Entfernen
                        </button>
                    </div>

                    <div class="row g-2">
                        <div
                            v-for="pool in orderedPools"
                            :key="pool.id"
                            class="col-xl-6"
                        >
                            <label
                                class="card h-100 p-3 replacement-choice"
                                :class="{
                                    'border-primary bg-primary-subtle':
                                        Number(replacement.pool_id) === Number(pool.id),
                                    'opacity-75': !mayEdit,
                                }"
                            >
                                <span class="d-flex align-items-start gap-2">
                                    <input
                                        type="radio"
                                        class="form-check-input mt-1"
                                        :name="`replacement-choice-${index}`"
                                        :value="pool.id"
                                        :checked="Number(replacement.pool_id) === Number(pool.id)"
                                        :disabled="!mayEdit"
                                        @change="selectReplacementPool(replacement, pool.id)"
                                    />
                                    <span class="flex-grow-1">
                                        <span class="fw-semibold">{{ pool.name }}</span>
                                        <span
                                            v-if="Number(pool.id) === Number(primaryPoolId)"
                                            class="badge text-bg-primary ms-2"
                                        >
                                            Primärpool
                                        </span>
                                        <span class="d-block small mt-1">
                                            {{ poolmasterCoverageSummary(pool.id) }}
                                        </span>
                                        <span
                                            v-for="entry in poolmasterEntries(pool.id)"
                                            :key="entry.id"
                                            class="d-block text-muted small"
                                        >
                                            {{ entry.name }}:
                                            {{ formatCoverageRange(entry.start, entry.end) }}
                                        </span>
                                    </span>
                                </span>
                            </label>
                        </div>

                        <div class="col-xl-6">
                            <div
                                class="card h-100 p-3 replacement-choice"
                                :class="{
                                    'border-primary bg-primary-subtle': !replacement.pool_id,
                                    'opacity-75': !mayEdit,
                                }"
                            >
                                <label class="d-flex align-items-start gap-2 mb-0">
                                    <input
                                        type="radio"
                                        class="form-check-input mt-1"
                                        :name="`replacement-choice-${index}`"
                                        value="individual"
                                        :checked="!replacement.pool_id"
                                        :disabled="!mayEdit"
                                        @change="selectIndividualReplacement(replacement)"
                                    />
                                    <span class="fw-semibold">Einzelne Person</span>
                                </label>
                                <PeopleSelect
                                    v-if="!replacement.pool_id"
                                    v-model="replacement.users"
                                    class="mt-2"
                                    label="Vertreter:innen"
                                    :name="`replacement-users-${index}`"
                                    :people="users"
                                    :city="typedForm().user.cities?.[0] ?? null"
                                    :disabled="!mayEdit"
                                />
                            </div>
                        </div>
                    </div>

                    <div
                        v-if="replacement.pool_id && replacement.users?.length"
                        class="alert alert-info py-2 mt-3 mb-0"
                    >
                        Diese bestehende Vertretung verbindet einen Pool und einzelne Personen. Sie
                        bleibt erhalten, solange du keine neue Auswahl triffst.
                        <PeopleSelect
                            v-model="replacement.users"
                            class="mt-2"
                            label="Bereits zugeordnete Personen"
                            :name="`replacement-users-${index}`"
                            :people="users"
                            :city="typedForm().user.cities?.[0] ?? null"
                            :disabled="!mayEdit"
                        />
                    </div>

                    <DateRangeInput
                        v-model="replacement.range"
                        class="mt-3"
                        label="Zeitraum dieser Vertretung"
                        :disabled="!mayEdit"
                        @update:model-value="markReplacementRangeManual(replacement)"
                    />
                </div>

                <button
                    type="button"
                    class="btn btn-outline-primary"
                    :disabled="!mayEdit"
                    @click.prevent="addReplacement"
                >
                    <span class="mdi mdi-plus" />
                    Weitere Vertretung ergänzen
                </button>

                <FormTextarea
                    v-model="typedForm().replacement_notes"
                    class="mt-3"
                    label="Notizen für die Vertretung"
                    name="replacement_notes"
                    :disabled="!mayEdit"
                />
            </div>
        </section>

        <Accordion id="absence-editor-secondary-sections">
            <AccordionElement
                title="Beerdigungsverfügbarkeit nach der Rückkehr"
                icon="mdi mdi-calendar"
            >
                <p>
                    Während Ihrer Abwesenheit können Poolmaster:innen bereits Beerdigungsanfragen
                    für die Zeit nach Ihrer Rückkehr erhalten. Geben Sie hier an, wann Sie in den
                    ersten 14 Tagen nach Ihrer Abwesenheit Beerdigungen übernehmen können.
                </p>
                <p class="text-muted small">
                    Automatisch erkannte Abwesenheiten und Gottesdienste werden gesondert angezeigt
                    und ändern diese manuelle Einstellung nicht.
                </p>
                <FuneralAvailabilityCalendar
                    v-model="typedForm().funeral_availability"
                    :restrictions="typedForm().funeral_restrictions ?? {}"
                    :editable="mayEdit"
                />
            </AccordionElement>

            <AccordionElement
                :title="`Angehängte Dateien (${fileCount})`"
                icon="mdi mdi-paperclip"
            >
                <AttachmentList
                    :key="typedForm().attachments.length"
                    v-model="typedForm().attachments"
                    delete-route-name="absence.detach"
                    :parent-object="form"
                    parent-type="absence"
                    :upload-route="route('absence.attach', { absence: typedForm().id ?? 0 })"
                    chunk-upload-route="/api/attachment-uploads"
                    :chunk-target="{
                        target_type: 'App\\Models\\Leave\\Absence',
                        target_id: typedForm().id,
                    }"
                />
            </AccordionElement>
        </Accordion>
    </admin-layout>
</template>

<script>
import DateRangeInput from '../../components/Ui/elements/DateRangeInput.vue'
import { clone } from 'lodash'
import FormTextarea from '../../components/Ui/forms/FormTextarea.vue'
import CheckedProcessItem from '../../components/Ui/elements/CheckedProcessItem.vue'
import NavButton from '../../components/Ui/buttons/NavButton.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'
import FormDatePicker from '../../components/Ui/forms/FormDatePicker.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
import AttachmentList from '../../components/Ui/elements/AttachmentList.vue'
import Accordion from '../../components/Ui/accordion/Accordion.vue'
import AccordionElement from '../../components/Ui/accordion/AccordionElement.vue'
import SaveButton from '../../components/Ui/buttons/SaveButton.vue'
import {
    serializePlannerDateToBerlinDateString,
    serializePlannerDateToUtc,
} from '../../helpers/plannerDates'
import FuneralAvailabilityCalendar from '../../components/FuneralAvailabilityCalendar.vue'
import { resolveApiClient } from '../../components/Ui/apiClient'

/** @typedef {{ name: string }} AbsenceUserName */

/** @typedef {Array<AbsenceUserName> | null | undefined} AbsenceReviewers */

/** @typedef {{ users: unknown[], pool_id: number | string | null, from?: string | Date | null, to?: string | Date | null, range: [string | Date | null, string | Date | null], _autoGenerated?: boolean }} AbsenceReplacement */

/** @typedef {{ id: number, pool_id: number, user_id: number, name: string, start: string, end: string }} PoolmasterPeriod */

/**
 * @typedef {{
 *   id?: number | string | null,
 *   workflow_status: number,
 *   user: {
 *     needs_replacement?: boolean,
 *     vacation_admins?: AbsenceReviewers,
 *     vacation_approvers?: AbsenceReviewers,
 *     cities?: Array<{ id: number | string }>,
 *     pools?: Array<{ id: number | string, name: string, groupable?: boolean }>
 *   },
 *   checked_at?: string | null,
 *   checked_by?: AbsenceUserName | null,
 *   admin_notes?: string | null,
 *   approved_at?: string | null,
 *   approved_by?: AbsenceUserName | null,
 *   approver_notes?: string | null,
 *   reason?: string | null,
 *   sick_days?: boolean,
 *   internal_notes?: string | null,
 *   replacement_notes?: string | null,
 *   funeral_availability: Array<{date: string, morning: boolean, local_standard: boolean, afternoon: boolean}>,
 *   funeral_restrictions?: Record<string, Array<'absence'|'existing_service'>>,
 *   from?: string | Date | null,
 *   to?: string | Date | null,
 *   replacements: AbsenceReplacement[],
 *   attachments: import('../../components/Ui/elements/attachmentTypes').AttachmentRecord[]
 * }} AbsenceFormRecord
 */

/**
 * Erzeugt Standardwerte für die 14 Kalendertage nach dem Abwesenheitsende.
 *
 * @param {unknown} endDate Letzter Abwesenheitstag.
 * @returns {AbsenceFormRecord['funeral_availability']} Tage ohne Sonntage.
 */
function buildDefaultFuneralAvailability(endDate) {
    const end = serializePlannerDateToBerlinDateString(endDate)
    if (!/^\d{4}-\d{2}-\d{2}$/.test(end)) return []

    const date = new Date(`${end}T00:00:00Z`)
    const days = []
    for (let offset = 1; offset <= 14; offset++) {
        const next = new Date(date)
        next.setUTCDate(next.getUTCDate() + offset)
        if (next.getUTCDay() === 0) continue
        days.push({
            date: next.toISOString().slice(0, 10),
            morning: true,
            local_standard: true,
            afternoon: true,
        })
    }
    return days
}

export default {
    name: 'AbsenceEditor',

    components: {
        Accordion,
        AccordionElement,
        AttachmentList,
        PeopleSelect,
        FormDatePicker,
        FormCheck,
        FormInput,
        NavButton,
        CheckedProcessItem,
        FormTextarea,
        DateRangeInput,
        SaveButton,
        FuneralAvailabilityCalendar,
    },

    props: {
        absence: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        users: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        mayCheck: {
            type: Boolean,
            default: false,
        },
        mayApprove: {
            type: Boolean,
            default: false,
        },
        maySelfAdminister: {
            type: Boolean,
            default: false,
        },
        isNewAbsence: {
            type: Boolean,
            default: false,
        },
    },

    data() {
        const absence = /** @type {AbsenceFormRecord} */ (/** @type {unknown} */ (this.absence))
        const form = this.$inertia.form({
            ...absence,
            replacements:
                /** @type {import('@inertiajs/core').FormDataType<AbsenceReplacement>[] & AbsenceReplacement[]} */ (
                    (absence.replacements ?? []).map((replacement) => ({
                        ...replacement,
                        range: Array.isArray(replacement.range)
                            ? replacement.range
                            : [replacement.from ?? null, replacement.to ?? null],
                    }))
                ),
            funeral_availability: /** @type {AbsenceFormRecord['funeral_availability']} */ (
                Array.isArray(absence.funeral_availability)
                    ? absence.funeral_availability
                    : buildDefaultFuneralAvailability(absence.to)
            ),
            attachments:
                /** @type {import('../../components/Ui/elements/attachmentTypes').AttachmentRecord[]} */ (
                    absence.attachments ?? []
                ),
        })

        return {
            form,
            setApproved: [2, 11].includes(Number(absence.workflow_status)),
            poolmasters: /** @type {PoolmasterPeriod[]} */ ([]),
            poolmastersLoading: false,
            poolmastersError: '',
            poolmastersRequestVersion: 0,
        }
    },

    computed: {
        isPersisted() {
            return !!this.typedForm().id
        },
        role() {
            if (this.maySelfAdminister) {
                return 'self-editor'
            }

            if (!this.mayEdit) {
                return 'readonly'
            }

            if (this.mayApprove) {
                return 'approver'
            }

            if (this.mayCheck) {
                return 'admin'
            }

            return 'editor'
        },
        mayEdit() {
            const workflowStatus = Number(this.typedForm().workflow_status)

            if (this.maySelfAdminister) {
                return true
            }

            return (
                (this.mayCheck && workflowStatus === 0) ||
                (this.mayApprove && workflowStatus === 1) ||
                workflowStatus <= 0
            )
        },
        mayDelete() {
            const workflowStatus = Number(this.typedForm().workflow_status)

            return !!(
                this.typedForm().id &&
                ((this.role === 'editor' && workflowStatus === 0) ||
                    this.role === 'self-editor' ||
                    this.mayCheck ||
                    this.mayApprove)
            )
        },
        /**
         * Determine whether the absence is part of a configured approval workflow.
         *
         * @returns {boolean} True when an administrator or approver is configured.
         */
        hasApprovalWorkflow() {
            return Boolean(
                this.typedForm().user?.vacation_admins?.length ||
                this.typedForm().user?.vacation_approvers?.length,
            )
        },
        /**
         * Return the first groupable pool as the preferred replacement pool.
         *
         * @returns {number|string|null} Primary pool id.
         */
        primaryPoolId() {
            return this.typedForm().user?.pools?.find((pool) => pool.groupable)?.id ?? null
        },
        /**
         * Place the primary pool first, followed by other groupable pools and then remaining pools.
         *
         * @returns {Array<{id: number|string, name: string, groupable?: boolean}>} Ordered pools.
         */
        orderedPools() {
            return [...(this.typedForm().user?.pools ?? [])].sort((left, right) => {
                if (Number(left.id) === Number(this.primaryPoolId)) return -1
                if (Number(right.id) === Number(this.primaryPoolId)) return 1
                if (left.groupable === right.groupable) return left.name.localeCompare(right.name)
                return left.groupable ? -1 : 1
            })
        },
        // ✅ bridge for new DateRangeInput
        dateRange: {
            get() {
                return [this.typedForm().from, this.typedForm().to]
            },
            /**
             * Setzt den gewählten Zeitraum im Formular.
             *
             * @param {[string | Date | null, string | Date | null]} value Gewählter Zeitraum.
             */
            set([from, to]) {
                const previousFrom = this.typedForm().from
                const previousTo = this.typedForm().to
                this.typedForm().from = from ? this.serializePlannerDate(from) : null
                this.typedForm().to = to ? this.serializePlannerDate(to, true) : null
                this.synchronizeFuneralAvailabilityRange?.()
                this.synchronizeDefaultReplacementRange(previousFrom, previousTo)
                this.loadPoolmasterCoverage()
            },
        },

        fileCount() {
            return this.typedForm().attachments.length
        },
    },
    watch: {
        setApproved(value) {
            if (!this.maySelfAdminister) return

            this.typedForm().workflow_status = value ? 11 : 10
        },
    },

    mounted() {
        this.ensureDefaultReplacement()
        this.loadPoolmasterCoverage()
    },

    methods: {
        /**
         * Liefert das Inertia-Formular mit der dokumentierten Absence-Struktur.
         *
         * @returns {AbsenceFormRecord} Formular mit typisierten Feldern.
         */
        typedForm() {
            return /** @type {AbsenceFormRecord} */ (/** @type {unknown} */ (this.form))
        },
        /**
         * Serialisiert ein Datum im Planer-Zeitformat.
         *
         * @param {string | Date | import('luxon').DateTime | null} value Datumswert.
         * @param {boolean} endOfDay Ob das Tagesende verwendet wird.
         * @returns {string | null} Serialisiertes Datum.
         */
        serializePlannerDate(value, endOfDay = false) {
            return serializePlannerDateToUtc(value, { endOfDay })
        },
        /**
         * Erzeugt die Standardverfügbarkeit der 14 Kalendertage nach dem Abwesenheitsende.
         *
         * @param {unknown} endDate Letzter Abwesenheitstag.
         * @returns {AbsenceFormRecord['funeral_availability']} Standardwerte ohne Sonntage.
         */
        defaultFuneralAvailability(endDate) {
            return buildDefaultFuneralAvailability(endDate)
        },
        /**
         * Erhält manuelle Werte für enthaltene Tage und ergänzt den neuen Zeitraum.
         *
         * @returns {void}
         */
        synchronizeFuneralAvailabilityRange() {
            const dates = this.defaultFuneralAvailability(this.typedForm().to)
            const existing = new Map(
                this.typedForm().funeral_availability.map((entry) => [entry.date, entry]),
            )
            this.typedForm().funeral_availability = dates.map(
                (entry) => existing.get(entry.date) ?? entry,
            )
        },
        /**
         * Erzeugt den Hinweistext für noch ausstehende Prüfungen.
         *
         * @param {AbsenceReviewers} users Betroffene Prüferinnen und Prüfer.
         * @param {string} action Auszuführende Handlung.
         * @returns {string} Hinweistext.
         */
        needsCheckText(users, action) {
            if (!users || !users.length) {
                return `Dieser Antrag muss noch ${action} werden.`
            }

            return `Dieser Antrag muss noch von ${users.map((user) => user.name).join(', ')} ${action} werden.`
        },

        /**
         * Add the initial full-period replacement only during the one-time create redirect.
         *
         * @returns {void}
         */
        ensureDefaultReplacement() {
            if (!this.isNewAbsence || !this.typedForm().user?.needs_replacement) return
            if (this.typedForm().replacements.length > 0) return

            this.typedForm().replacements.push({
                users: [],
                pool_id: this.primaryPoolId,
                range: [this.typedForm().from ?? null, this.typedForm().to ?? null],
                _autoGenerated: true,
            })
        },

        /**
         * Keep an automatically created row full-period while it still follows the prior period.
         *
         * @param {string | Date | null | undefined} previousFrom Previous absence start.
         * @param {string | Date | null | undefined} previousTo Previous absence end.
         * @returns {void}
         */
        synchronizeDefaultReplacementRange(previousFrom, previousTo) {
            const replacement = this.typedForm().replacements.find((item) => item._autoGenerated)
            if (!replacement) return

            const followsAbsence =
                String(replacement.range?.[0] ?? '') === String(previousFrom ?? '') &&
                String(replacement.range?.[1] ?? '') === String(previousTo ?? '')
            if (!followsAbsence) {
                replacement._autoGenerated = false
                return
            }

            replacement.range = [this.typedForm().from ?? null, this.typedForm().to ?? null]
        },

        /**
         * Select a pool and clear any individual-person selection in this replacement row.
         *
         * @param {AbsenceReplacement} replacement Replacement row.
         * @param {number|string} poolId Selected pool identifier.
         * @returns {void}
         */
        selectReplacementPool(replacement, poolId) {
            replacement.pool_id = poolId
            replacement.users = []
        },

        /**
         * Select an individual replacement and clear the pool assignment.
         *
         * @param {AbsenceReplacement} replacement Replacement row.
         * @returns {void}
         */
        selectIndividualReplacement(replacement) {
            replacement.pool_id = null
        },

        /**
         * Mark a replacement period as explicitly edited by the user.
         *
         * @param {AbsenceReplacement} replacement Changed replacement row.
         * @returns {void}
         */
        markReplacementRangeManual(replacement) {
            replacement._autoGenerated = false
        },

        /**
         * Load poolmaster assignments overlapping the currently selected absence period.
         *
         * @returns {Promise<void>} Completion of the API request.
         */
        async loadPoolmasterCoverage() {
            const requestVersion = ++this.poolmastersRequestVersion
            const from = serializePlannerDateToBerlinDateString(this.typedForm().from)
            const to = serializePlannerDateToBerlinDateString(this.typedForm().to)
            if (
                !this.orderedPools.length ||
                !/^\d{4}-\d{2}-\d{2}$/.test(from) ||
                !/^\d{4}-\d{2}-\d{2}$/.test(to)
            ) {
                this.poolmasters = []
                this.poolmastersLoading = false
                this.poolmastersError = ''
                return
            }

            this.poolmastersLoading = true
            this.poolmastersError = ''
            try {
                const response = await resolveApiClient(this.$api).get(
                    route('api.absences.poolmasters.period', { absence: this.typedForm().id }),
                    { params: { from, to } },
                )
                if (requestVersion === this.poolmastersRequestVersion) {
                    this.poolmasters = response.data.poolmasters
                }
            } catch {
                if (requestVersion === this.poolmastersRequestVersion) {
                    this.poolmasters = []
                    this.poolmastersError =
                        'Die Poolmaster:innen-Belegung konnte nicht geladen werden.'
                }
            } finally {
                if (requestVersion === this.poolmastersRequestVersion) {
                    this.poolmastersLoading = false
                }
            }
        },

        /**
         * Return poolmaster assignments that overlap a pool and the selected period.
         *
         * @param {number|string} poolId Pool identifier.
         * @returns {PoolmasterPeriod[]} Matching assignments.
         */
        poolmasterEntries(poolId) {
            return this.poolmasters.filter((entry) => Number(entry.pool_id) === Number(poolId))
        },

        /**
         * Summarize whether a pool has poolmaster assignments for the selected period.
         *
         * @param {number|string} poolId Pool identifier.
         * @returns {string} Coverage summary.
         */
        poolmasterCoverageSummary(poolId) {
            if (this.poolmastersLoading) return 'Poolmaster:innen-Belegung wird geladen …'
            if (this.poolmastersError) return this.poolmastersError

            const [from, to] = this.selectedBerlinDateRange()
            if (!from || !to) return 'Zeitraum auswählen, um die Belegung zu sehen'

            const days = new Set()
            for (const entry of this.poolmasterEntries(poolId)) {
                const start = entry.start > from ? entry.start : from
                const end = entry.end < to ? entry.end : to
                for (
                    const day = new Date(`${start}T00:00:00Z`);
                    day <= new Date(`${end}T00:00:00Z`);
                    day.setUTCDate(day.getUTCDate() + 1)
                ) {
                    days.add(day.toISOString().slice(0, 10))
                }
            }

            if (!days.size) return 'Keine Poolmaster:innen eingetragen'
            const totalDays =
                Math.round(
                    (Date.parse(`${to}T00:00:00Z`) - Date.parse(`${from}T00:00:00Z`)) / 86400000,
                ) + 1
            return days.size >= totalDays
                ? `Für den gesamten Zeitraum eingeteilt (${days.size} Tage)`
                : `Teilweise eingeteilt (${days.size} von ${totalDays} Tagen)`
        },

        /**
         * Clip a poolmaster assignment to the selected absence period and format it for display.
         *
         * @param {string} start Assignment start.
         * @param {string} end Assignment end.
         * @returns {string} Localized inclusive period.
         */
        formatCoverageRange(start, end) {
            const [from, to] = this.selectedBerlinDateRange()
            if (!from || !to) return ''

            const clippedStart = start > from ? start : from
            const clippedEnd = end < to ? end : to
            const formattedStart = moment(clippedStart).locale('de').format('DD.MM.YYYY')
            const formattedEnd = moment(clippedEnd).locale('de').format('DD.MM.YYYY')
            return clippedStart === clippedEnd
                ? formattedStart
                : `${formattedStart}–${formattedEnd}`
        },

        /**
         * Return the selected period as Berlin calendar-date strings.
         *
         * @returns {[string|null, string|null]} Inclusive date range.
         */
        selectedBerlinDateRange() {
            const from = serializePlannerDateToBerlinDateString(this.typedForm().from)
            const to = serializePlannerDateToBerlinDateString(this.typedForm().to)
            return [
                /^\d{4}-\d{2}-\d{2}$/.test(from) ? from : null,
                /^\d{4}-\d{2}-\d{2}$/.test(to) ? to : null,
            ]
        },

        addReplacement() {
            this.typedForm().replacements.push({
                users: [],
                pool_id: null,
                range: [this.typedForm().from ?? null, this.typedForm().to ?? null],
                _autoGenerated: false,
            })
        },

        /**
         * Entfernt die Vertretung am angegebenen Index.
         *
         * @param {number | string} index Index der zu entfernenden Vertretung.
         * @returns {void}
         */
        deleteReplacement(index) {
            this.typedForm().replacements.splice(Number(index), 1)
        },

        prepareForm() {
            const source = this.typedForm()
            const record = /** @type {AbsenceFormRecord} */ (
                /** @type {unknown} */ (clone(this.form))
            )

            record.from = this.serializePlannerDate(source.from ?? null)
            record.to = this.serializePlannerDate(source.to ?? null, true)

            record.replacements = source.replacements.map(({ _autoGenerated, ...replacement }) => ({
                ...replacement,
                from: replacement.range?.[0]
                    ? this.serializePlannerDate(replacement.range[0])
                    : null,
                to: replacement.range?.[1]
                    ? this.serializePlannerDate(replacement.range[1], true)
                    : null,
            }))

            if (this.maySelfAdminister) {
                record.workflow_status = this.setApproved ? 11 : 10
            } else if (this.role === 'editor') {
                record.workflow_status = 0
            }

            if (record.sick_days && record.reason === 'Urlaub') {
                record.reason = 'Krankheit'
            }

            return record
        },

        saveAbsence() {
            const routeName = this.isPersisted ? 'absence.update' : 'absence.store'
            const parameters = this.isPersisted ? { absence: this.typedForm().id } : {}

            const request = this.form.transform(() => this.prepareForm())
            request[this.isPersisted ? 'patch' : 'post'](route(routeName, parameters))
        },
        checkAndSave() {
            this.typedForm().workflow_status = 1
            this.saveAbsence()
        },
        approveAndSave() {
            this.typedForm().workflow_status = 2
            this.saveAbsence()
        },
        returnAndSave() {
            this.typedForm().workflow_status = 0
            this.saveAbsence()
        },
        rejectAbsence() {
            if (
                !confirm(
                    'Willst du diesen Abwesenheitseintrag wirklich ablehnen und in den Papierkorb verschieben?',
                )
            )
                return

            this.$inertia.delete(route('absence.destroy', { absence: this.typedForm().id }), {
                data: {
                    sendRejectionMail: true,
                    month: moment(this.typedForm().from).format('M'),
                    year: moment(this.typedForm().from).format('YYYY'),
                },
            })
        },
        deleteAbsence() {
            if (
                !confirm(
                    'Willst du diese Abwesenheit wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return

            this.$inertia.delete(route('absence.destroy', { absence: this.typedForm().id }), {
                data: {
                    month: moment(this.typedForm().from).format('M'),
                    year: moment(this.typedForm().from).format('YYYY'),
                },
            })
        },
    },
}
</script>

<style scoped>
.replacement-choice {
    cursor: pointer;
}

.replacement-choice:hover {
    border-color: var(--bs-primary);
}
</style>
