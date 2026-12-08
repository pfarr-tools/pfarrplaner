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

        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    :active-tab="myActiveTab"
                    title="Abwesenheit"
                    :switch-handler="true"
                    @tab="switchTab"
                />
                <TabHeader
                    v-if="typedForm().user.needs_replacement"
                    id="replacement"
                    :active-tab="myActiveTab"
                    title="Vertretung"
                    :switch-handler="true"
                    @tab="switchTab"
                />
                <TabHeader
                    id="funerals"
                    :active-tab="myActiveTab"
                    title="Beerdigungen"
                    :switch-handler="true"
                    @tab="switchTab"
                />
                <TabHeader
                    id="attachments"
                    :active-tab="myActiveTab"
                    title="Dateien"
                    :count="fileCount"
                    :switch-handler="true"
                    @tab="switchTab"
                />
            </TabHeaders>
        </template>

        <Tabs>
            <Tab
                id="home"
                :active-tab="myActiveTab"
            >
                <!-- ✅ NEW: v-model DateRangeInput -->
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

                <hr />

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
            </Tab>

            <Tab
                v-if="typedForm().user.needs_replacement"
                id="replacement"
                :active-tab="myActiveTab"
            >
                <FakeTable
                    :key="typedForm().replacements.length"
                    :columns="[3, 2, 4, 1]"
                    :headers="['Vertreter:in', 'oder: Pool', 'Zeitraum', '']"
                    collapsed-header="Vertreten durch"
                    class="mt-3"
                >
                    <div
                        v-for="(replacement, index) in typedForm().replacements"
                        :key="index"
                        class="row py-1 fake-table-row"
                    >
                        <div class="col-md-3">
                            <PeopleSelect
                                v-model="replacement.users"
                                :people="users"
                                :city="typedForm().user.cities?.[0] ?? null"
                                :disabled="!mayEdit"
                            />
                        </div>

                        <div class="col-md-2">
                            <FormSelectize
                                v-model="replacement.pool_id"
                                :options="typedForm().user.pools ?? []"
                            />
                        </div>

                        <div class="col-md-4">
                            <!-- ✅ NEW: replacement uses v-model too -->
                            <DateRangeInput
                                v-model="replacement.range"
                                :disabled="!mayEdit"
                            />
                        </div>

                        <div class="col-md-1 text-end">
                            <button
                                class="btn btn-danger"
                                :disabled="!mayEdit"
                                @click.prevent="deleteReplacement(index)"
                            >
                                <span class="mdi mdi-delete" />
                            </button>
                        </div>
                    </div>
                </FakeTable>

                <button
                    class="btn btn-light"
                    :disabled="!mayEdit"
                    @click.prevent="addReplacement"
                >
                    Vertretung hinzufügen
                </button>

                <hr />

                <FormTextarea
                    v-model="typedForm().replacement_notes"
                    label="Notizen für die Vertretung"
                    name="replacement_notes"
                    :disabled="!mayEdit"
                />
            </Tab>

            <Tab
                id="funerals"
                :active-tab="myActiveTab"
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
            </Tab>

            <Tab
                id="attachments"
                :active-tab="myActiveTab"
            >
                <h3>Angehängte Dateien</h3>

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
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import DateRangeInput from '../../components/Ui/elements/DateRangeInput.vue'
import { clone } from 'lodash'
import FormTextarea from '../../components/Ui/forms/FormTextarea.vue'
import CheckedProcessItem from '../../components/Ui/elements/CheckedProcessItem.vue'
import NavButton from '../../components/Ui/buttons/NavButton.vue'
import TabHeaders from '../../components/Ui/tabHeaders.vue'
import TabHeader from '../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../components/Ui/tabs/tabs.vue'
import Tab from '../../components/Ui/tabs/tab.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'
import FormDatePicker from '../../components/Ui/forms/FormDatePicker.vue'
import FakeTable from '../../components/Ui/FakeTable.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import AttachmentList from '../../components/Ui/elements/AttachmentList.vue'
import SaveButton from '../../components/Ui/buttons/SaveButton.vue'
import {
    serializePlannerDateToBerlinDateString,
    serializePlannerDateToUtc,
} from '../../helpers/plannerDates'
import FuneralAvailabilityCalendar from '../../components/FuneralAvailabilityCalendar.vue'

/** @typedef {{ name: string }} AbsenceUserName */

/** @typedef {Array<AbsenceUserName> | null | undefined} AbsenceReviewers */

/** @typedef {{ users: unknown[], pool_id: number | string | null, range: [string | Date | null, string | Date | null] }} AbsenceReplacement */

/**
 * @typedef {{
 *   id?: number | string | null,
 *   workflow_status: number,
 *   user: {
 *     needs_replacement?: boolean,
 *     vacation_admins?: AbsenceReviewers,
 *     vacation_approvers?: AbsenceReviewers,
 *     cities?: Array<{ id: number | string }>,
 *     pools?: Array<{ id: number | string }>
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
        AttachmentList,
        FormSelectize,
        PeopleSelect,
        FakeTable,
        FormDatePicker,
        FormCheck,
        FormInput,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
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
        activeTab: {
            type: String,
            default: '',
        },
    },

    data() {
        const absence = /** @type {AbsenceFormRecord} */ (/** @type {unknown} */ (this.absence))
        const form = this.$inertia.form({
            ...absence,
            replacements:
                /** @type {import('@inertiajs/core').FormDataType<AbsenceReplacement>[] & AbsenceReplacement[]} */ (
                    absence.replacements ?? []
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
            myActiveTab: this.activeTab ?? 'home',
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
                this.typedForm().from = from ? this.serializePlannerDate(from) : null
                this.typedForm().to = to ? this.serializePlannerDate(to, true) : null
                this.synchronizeFuneralAvailabilityRange?.()
            },
        },

        fileCount() {
            return this.typedForm().attachments.length
        },
    },
    watch: {
        activeTab(value) {
            this.myActiveTab = value ?? 'home'
        },
        setApproved(value) {
            if (!this.maySelfAdminister) return

            this.typedForm().workflow_status = value ? 11 : 10
        },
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

        addReplacement() {
            this.typedForm().replacements.push({
                users: [],
                pool_id: null,
                range: [this.typedForm().from ?? null, this.typedForm().to ?? null],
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

            record.replacements = source.replacements.map((replacement) => ({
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

        /**
         * Wechselt den aktiven Reiter.
         *
         * @param {string} tab Kennung des Reiters.
         * @returns {void}
         */
        switchTab(tab) {
            this.myActiveTab = tab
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
