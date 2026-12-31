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
    <admin-layout :title="'Taufe von ' + baptismRecord.candidate_name">
        <template #after-flash>
            <AutoSaveNotice
                :draft-available="Boolean(autoSaveDraft && !autoSaveDraftHandled)"
                :status="autoSaveStatus"
                @restore="restoreAutoSaveDraft"
                @discard="discardAutoSaveDraft"
            />
        </template>
        <template #navbar-left>
            <button
                class="btn btn-primary"
                title="Speichern"
                @click.prevent="saveBaptism"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" />
                <span class="d-none d-md-inline">Speichern</span></button
            >&nbsp;
            <button
                v-if="myBaptism.id"
                class="btn btn-danger"
                title="Löschen"
                @click.prevent="deleteBaptism"
            >
                <span class="d-inline d-md-none mdi mdi-delete" />
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    title="Allgemeines"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="
                        !myBaptism.needs_dimissorial || myBaptism.dimissorial_received ? 1 : 0
                    "
                />
                <TabHeader
                    id="prep"
                    title="Vorbereitung"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="prepChecks() ? 1 : 0"
                />
                <TabHeader
                    id="attachments"
                    title="Dateien"
                    :active-tab="activeTab"
                    :count="myBaptism.attachments.length + Object.keys(autoAttachments).length"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <fieldset>
                    <legend>Gottesdienst</legend>
                    <FormSelectize
                        v-model="myBaptism.service_id"
                        label="Taufgottesdienst"
                        name="service_id"
                        :options="services"
                        id-key="id"
                        title-key="name"
                        help="Leer lassen, um dies als Taufanfrage einzuordnen"
                        :settings="myServicePickerConfig"
                    />
                    <FormSelectize
                        v-model="myBaptism.city_id"
                        label="Kirchengemeinde"
                        :options="cities"
                        id-key="id"
                        title-key="name"
                        name="city_id"
                    />
                </fieldset>
                <fieldset>
                    <legend>Täufling</legend>
                    <div class="row">
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.candidate_name"
                                name="candidate_name"
                                label="Name des Täuflings"
                            />
                        </div>
                        <div class="col-md-6">
                            <FormGroup label="Zu verwendendes Pronomen">
                                <div>
                                    <div
                                        v-for="pronounSet in pronounSetList"
                                        :key="'pronouns_' + pronounSet.key"
                                        class="form-check-inline"
                                    >
                                        <label class="form-check-label">
                                            <input
                                                v-model="myBaptism.pronoun_set"
                                                type="radio"
                                                class="form-check-input"
                                                :value="pronounSet.key"
                                            />{{ pronounSet.label }}
                                        </label>
                                    </div>
                                </div>
                            </FormGroup>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <FormDatePicker
                                v-model="myBaptism.dob"
                                label="Geburtsdatum"
                                name="dob"
                                :config="myDatePickerConfig"
                            />
                        </div>
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.birth_place"
                                label="Geburtsort"
                                name="birth_place"
                            />
                        </div>
                    </div>
                    <FormInput
                        v-model="myBaptism.candidate_address"
                        label="Adresse"
                    />
                    <div class="row">
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.candidate_zip"
                                name="candidate_zip"
                                label="PLZ"
                            />
                        </div>
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.candidate_city"
                                name="candidate_city"
                                label="Ort"
                            />
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.candidate_phone"
                                name="candidate_phone"
                                label="Telefon"
                            />
                        </div>
                        <div class="col-md-6">
                            <FormInput
                                v-model="myBaptism.candidate_email"
                                name="candidate_email"
                                label="E-Mailadresse"
                                type="email"
                            />
                        </div>
                    </div>
                </fieldset>
                <DimissorialFormPart :parent="myBaptism" />
            </Tab>
            <Tab
                id="prep"
                :active-tab="activeTab"
            >
                <fieldset id="fsPrep">
                    <legend>Erstkontakt</legend>
                    <div class="row">
                        <div class="col-md-4">
                            <FormInput
                                v-model="myBaptism.first_contact_with"
                                name="first_contact_with"
                                label="Erstkontakt mit"
                                :is-checked-item="true"
                            />
                        </div>
                        <div class="col-md-4">
                            <FormDatePicker
                                v-model="myBaptism.first_contact_on"
                                label="Datum"
                                :is-checked-item="true"
                                name="first_contact_on"
                                :config="myDatePickerConfig"
                            />
                        </div>
                        <div class="col-md-4">
                            <FormDatePicker
                                v-model="myBaptism.appointment"
                                label="Taufgespräch"
                                :is-checked-item="true"
                                name="appointment"
                                :config="myDateTimePickerConfig"
                            />
                        </div>
                    </div>
                </fieldset>
                <fieldset>
                    <legend>Wichtige Informationen</legend>
                    <FormBibleReferenceInput
                        v-model="myBaptism.text"
                        name="text"
                        label="Taufspruch"
                        is-checked-item="1"
                        :sources="{}"
                    />
                    <FormTextarea
                        v-model="myBaptism.notes"
                        name="notes"
                        label="Notizen aus dem Taufgespräch"
                    />
                </fieldset>
                <fieldset>
                    <legend>Unterlagen</legend>
                    <div
                        v-if="!hasRegistrationForm"
                        class="mb-3"
                    >
                        <p>
                            Wenn das Anmeldeformular in AHAS Online erstellt wurde, kannst du es
                            hier hochladen:
                        </p>
                        <FormFileUploader
                            v-model="myBaptism.attachments"
                            :single="true"
                            :parent="myBaptism"
                            :upload-route="route('baptism.attach', { baptism: myBaptism.id })"
                            title="Anmeldeformular"
                        />
                    </div>
                    <div v-else>
                        <CheckedProcessItem
                            :check="true"
                            positive="Anmeldedaten aufgenommen und Anmeldeformular erstellt"
                        />
                        <FormCheck
                            v-model="myBaptism.signed"
                            label="Anmeldung unterschrieben"
                            name="signed"
                            :is-checked-item="true"
                        />
                        <FormCheck
                            v-model="myBaptism.docs_ready"
                            label="Urkunden erstellt"
                            name="ready"
                            :is-checked-item="true"
                        />
                        <FormInput
                            v-model="myBaptism.docs_where"
                            label="Urkunden hinterlegt"
                            name="docs_where"
                            class="mt-3"
                            help="Wo sind die Unterlagen hinterlegt?"
                            :is-checked-item="true"
                        />
                    </div>
                    <FormCheck
                        v-model="myBaptism.processed"
                        name="processed"
                        label="Kirchenbucheintrag abgeschlossen"
                        is-checked-item
                    />
                </fieldset>
            </Tab>
            <Tab
                id="attachments"
                :active-tab="activeTab"
            >
                <fieldset>
                    <legend>Angehängte Dateien</legend>
                    <FakeAttachment
                        v-for="(attachment, attachmentIndex) in autoAttachments"
                        :key="'_auto_attachment_' + attachmentIndex"
                        :title="attachment.title"
                        :icon="attachment.icon"
                        :description="attachment.description"
                        :extension="attachment.extension"
                        :use-inertia="attachment.hasSetup"
                        :href="
                            route(
                                attachment.hasSetup ? 'auto-attachment.setup' : 'auto-attachment',
                                {
                                    type: 'baptism',
                                    attachment: attachment.key,
                                    attachable: myBaptism.id,
                                },
                            )
                        "
                    />
                    <AttachmentList
                        :key="myBaptism.attachments.length"
                        v-model="myBaptism.attachments"
                        delete-route-name="baptism.detach"
                        :parent-object="myBaptism"
                        parent-type="baptism"
                        :upload-route="route('baptism.attach', { baptism: myBaptism.id })"
                        chunk-upload-route="/api/attachment-uploads"
                        :chunk-target="{
                            target_type: 'App\\Models\\Rites\\Baptism',
                            target_id: myBaptism.id,
                        }"
                    />
                </fieldset>
                <fieldset>
                    <legend>Hinweis</legend>
                    <div class="mt-2">
                        <small
                            >Das Anmeldeformular zur Taufe bitte nicht hier, sondern im Register
                            "Vorbereitung" hochladen.</small
                        >
                    </div>
                </fieldset>
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import { useForm } from '@inertiajs/vue3'
import __ from 'lodash'
import AutoSaveNotice from '../../components/RiteEditors/AutoSaveNotice.vue'
import {
    buildRiteAutosavePayload,
    clearRiteDraft,
    getRiteDraft,
    isRiteAutosaveConflict,
    saveRiteDraft,
    updateRiteBaseTimestamp,
} from '../../helpers/riteAutoSave'
import TabHeaders from '../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../components/Ui/tabs/tabHeader.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import Tab from '../../components/Ui/tabs/tab.vue'
import Tabs from '../../components/Ui/tabs/tabs.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import AttachmentList from '../../components/Ui/elements/AttachmentList.vue'
import CheckedProcessItem from '../../components/Ui/elements/CheckedProcessItem.vue'
import FormTextarea from '../../components/Ui/forms/FormTextarea.vue'
import DimissorialFormPart from '../../components/RiteEditors/DimissorialFormPart.vue'
import FormBibleReferenceInput from '../../components/Ui/forms/FormBibleReferenceInput.vue'
import FakeAttachment from '../../components/Ui/elements/FakeAttachment.vue'
import FormDatePicker from '../../components/Ui/forms/FormDatePicker.vue'
import FormFileUploader from '../../components/Ui/forms/FormFileUploader.vue'

/**
 * Formats a date value for the baptism form.
 * @param {*} value Date value.
 * @returns {*} Formatted date value.
 */
function formatDateValue(value) {
    if (!value) return value
    if (typeof value === 'string' && moment(value, 'DD.MM.YYYY', true).isValid()) return value
    return moment(value).format('DD.MM.YYYY')
}

/**
 * Formats a date and time value for the baptism form.
 * @param {*} value Date and time value.
 * @returns {*} Formatted date and time value.
 */
function formatDateTimeValue(value) {
    if (!value) return value
    if (typeof value === 'string' && moment(value, 'DD.MM.YYYY HH:mm', true).isValid()) return value
    return moment(value).format('DD.MM.YYYY HH:mm')
}

/**
 * Bereitet eine Taufe für die Bearbeitung vor.
 *
 * @param {import('./Types/RiteTypes').BaptismFormData} baptism Taufeintrag.
 * @param {string} currentUserName Name des aktuellen Benutzers.
 * @returns {import('./Types/RiteTypes').BaptismFormData} Aufbereitete Formulardaten.
 */
function formatBaptismForForm(baptism, currentUserName) {
    const formData = __.cloneDeep(baptism)
    formData.attachments = formData.attachments || []
    formData.dob = formatDateValue(formData.dob)
    formData.first_contact_on = formData.first_contact_on
        ? formatDateValue(formData.first_contact_on)
        : moment().format('DD.MM.YYYY')
    formData.appointment = formatDateTimeValue(formData.appointment)
    formData.dimissorial_requested = formatDateValue(formData.dimissorial_requested)
    formData.dimissorial_received = formatDateValue(formData.dimissorial_received)
    formData.first_contact_with = formData.first_contact_with || currentUserName

    return formData
}

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * @typedef {Object} AutoAttachment
 * @property {string} title Angezeigter Name des generierten Anhangs.
 * @property {string | null} icon Symbolklasse des Anhangs.
 * @property {string | null} description Beschreibung des Anhangs.
 * @property {string | null} extension Dateiendung des Anhangs.
 * @property {boolean} hasSetup Zusätzliche Einstellungen vorhanden.
 * @property {string | number} key Kennung für den Einstellungsaufruf.
 */

export default {
    name: 'BaptismEditor',
    components: {
        AutoSaveNotice,
        FakeAttachment,
        FormBibleReferenceInput,
        FormDatePicker,
        FormFileUploader,
        DimissorialFormPart,
        FormTextarea,
        CheckedProcessItem,
        AttachmentList,
        FormSelectize,
        FormCheck,
        Tabs,
        Tab,
        FormInput,
        FormGroup,
        TabHeader,
        TabHeaders,
    },
    props: {
        baptism: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        services: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        pronounSets: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        attachments: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        const baptismData = /** @type {import('./Types/RiteTypes').BaptismFormData} */ (
            /** @type {unknown} */ (this.baptism)
        )
        const myBaptism = useForm(
            formatBaptismForForm(baptismData, pageProps.currentUser.data.name),
        )
        const baseUpdatedAt =
            typeof baptismData.updated_at === 'string' ? baptismData.updated_at : null
        const autoSaveDraft =
            /** @type {import('./Types/RiteTypes').RiteDraft<import('./Types/RiteTypes').BaptismFormData> | null} */ (
                getRiteDraft('baptisms', baptismData.id)
            )
        return {
            myDatePickerConfig: {
                locale: 'de',
                format: 'DD.MM.YYYY',
                showClear: true,
            },
            myDateTimePickerConfig: {
                locale: 'de',
                format: 'DD.MM.YYYY HH:mm',
                showClear: true,
                sideBySide: true,
            },
            myServicePickerConfig: {
                searchField: ['name'],
                allowEmptyOption: true,
                showEmptyOptionInDropdown: true,
                emptyOptionLabel: 'noch nicht gewählt (Taufanfrage)',
                optgroupField: 'category',
                optgroupLabelField: 'groupName',
                optgroupValueField: 'groupName',
                optgroups: [
                    { groupName: 'Taufgottesdienste' },
                    { groupName: 'Andere Gottesdienste' },
                ],
            },
            activeTab: 'home',
            myBaptism: myBaptism,
            autoSaveDraft,
            autoSaveDraftHandled: !autoSaveDraft,
            baseUpdatedAt,
            autoSaveTimer: /** @type {number | null} */ (null),
            autoSavePending: false,
            autoSaveQueued: false,
            autoSaveStatus: '',
            hasUnsavedChanges: false,
        }
    },
    computed: {
        /**
         * Liefert die Taufe mit dem Vertragstyp des Formulars.
         *
         * @returns {import('./Types/RiteTypes').BaptismFormData} Taufeintrag.
         */
        baptismRecord() {
            return /** @type {import('./Types/RiteTypes').BaptismFormData} */ (
                /** @type {unknown} */ (this.baptism)
            )
        },
        /**
         * Liefert die Fürwort-Sets als konkrete Datensätze.
         *
         * @returns {import('./Types/RiteTypes').PronounSet[]} Fürwort-Sets.
         */
        pronounSetList() {
            return /** @type {import('./Types/RiteTypes').PronounSet[]} */ (
                /** @type {unknown} */ (this.pronounSets)
            )
        },
        /**
         * Liefert die automatisch erzeugten Anhänge als konkrete Datensätze.
         *
         * @returns {AutoAttachment[]} Generierte Anhänge.
         */
        autoAttachments() {
            return /** @type {AutoAttachment[]} */ (/** @type {unknown} */ (this.attachments))
        },
        autoSaveSnapshot() {
            return JSON.stringify(this.prepareBaptismForm())
        },
        hasRegistrationForm() {
            let found = false
            const attachments = /** @type {import('./Types/RiteTypes').RiteAttachment[]} */ (
                this.myBaptism.attachments
            )
            attachments.forEach((attachment) => {
                found = found || attachment.title === 'Anmeldeformular'
            })
            return found
        },
    },
    watch: {
        autoSaveSnapshot(snapshot) {
            this.queueAutoSave(snapshot)
        },
    },
    mounted() {
        window.addEventListener('online', this.retryAutoSave)
    },
    beforeUnmount() {
        window.removeEventListener('online', this.retryAutoSave)
        if (this.autoSaveTimer !== null) window.clearTimeout(this.autoSaveTimer)
        if (this.hasUnsavedChanges) this.persistAutoSaveDraft(this.autoSaveSnapshot)
    },
    methods: {
        /**
         * Speichert einen Formular-Snapshot lokal als Entwurf.
         *
         * @param {string} snapshot Serialisierte Formulardaten.
         * @returns {void}
         */
        persistAutoSaveDraft(snapshot) {
            const data = JSON.parse(snapshot)
            saveRiteDraft('baptisms', this.myBaptism.id, data)
            this.autoSaveDraft = { data, updatedAt: new Date().toISOString() }
        },
        /**
         * Veranlasst das entprellte Speichern eines Formular-Snapshots.
         *
         * @param {string} snapshot Serialisierte Formulardaten.
         * @returns {void}
         */
        queueAutoSave(snapshot) {
            if (!this.autoSaveDraftHandled) return
            this.hasUnsavedChanges = true
            this.persistAutoSaveDraft(snapshot)
            if (!window.navigator.onLine) {
                this.autoSaveStatus =
                    'Änderungen sind auf diesem Gerät gesichert und werden bei Verbindung synchronisiert.'
                return
            }
            this.autoSaveStatus = 'Änderungen werden gespeichert …'
            if (this.autoSaveTimer !== null) window.clearTimeout(this.autoSaveTimer)
            this.autoSaveTimer = window.setTimeout(() => this.syncAutoSave(snapshot), 1000)
        },
        /**
         * Synchronisiert einen Formular-Snapshot mit dem Server.
         *
         * @param {string} snapshot Serialisierte Formulardaten.
         * @returns {Promise<void>}
         */
        async syncAutoSave(snapshot) {
            if (this.autoSavePending) {
                this.autoSaveQueued = true
                return
            }
            this.autoSavePending = true
            try {
                const response = await window.axios.patch(
                    window.route('baptisms.update', { modelId: this.myBaptism.id }),
                    buildRiteAutosavePayload(snapshot, this.baseUpdatedAt),
                    { timeout: 10000 },
                )
                this.baseUpdatedAt = updateRiteBaseTimestamp(response, this.baseUpdatedAt)
                if (clearRiteDraft('baptisms', this.myBaptism.id, snapshot)) {
                    this.autoSaveDraft = null
                    this.hasUnsavedChanges = false
                    this.autoSaveStatus = 'Alle Änderungen gespeichert.'
                }
            } catch (error) {
                this.autoSaveStatus = isRiteAutosaveConflict(error)
                    ? 'Konflikt: Der Datensatz wurde zwischenzeitlich geändert. Der lokale Entwurf bleibt erhalten.'
                    : 'Änderungen sind auf diesem Gerät gesichert; Synchronisierung fehlgeschlagen.'
                const requestError = /** @type {{ response?: unknown }} */ (error)
                if (!requestError.response && window.navigator.onLine) {
                    this.autoSaveTimer = window.setTimeout(
                        () => this.syncAutoSave(this.autoSaveSnapshot),
                        5000,
                    )
                }
            } finally {
                this.autoSavePending = false
                if (this.autoSaveQueued) {
                    this.autoSaveQueued = false
                    this.syncAutoSave(this.autoSaveSnapshot)
                }
            }
        },
        /**
         * Versucht einen lokalen Entwurf erneut zu synchronisieren.
         *
         * @returns {void}
         */
        retryAutoSave() {
            if (!this.autoSaveDraftHandled || !this.autoSaveDraft) return
            this.syncAutoSave(JSON.stringify(this.autoSaveDraft.data))
        },
        /**
         * Stellt einen lokal gespeicherten Entwurf wieder her.
         *
         * @returns {void}
         */
        restoreAutoSaveDraft() {
            if (!this.autoSaveDraft) return
            this.autoSaveDraftHandled = true
            const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            const restored = formatBaptismForForm(
                { ...this.myBaptism.data(), ...this.autoSaveDraft.data },
                pageProps.currentUser.data.name,
            )
            const form = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (this.myBaptism)
            )
            const source = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (restored)
            )
            Object.keys(restored).forEach((key) => {
                if (!['id', 'attachments'].includes(key)) form[key] = source[key]
            })
            this.myBaptism.clearErrors()
            this.autoSaveStatus = 'Entwurf wiederhergestellt.'
        },
        /**
         * Verwirft einen lokal gespeicherten Entwurf.
         *
         * @returns {void}
         */
        discardAutoSaveDraft() {
            if (this.autoSaveDraft) {
                clearRiteDraft(
                    'baptisms',
                    this.myBaptism.id,
                    JSON.stringify(this.autoSaveDraft.data),
                )
            }
            this.autoSaveDraft = null
            this.autoSaveDraftHandled = true
        },
        prepChecks() {
            return (
                this.myBaptism.first_contact_with &&
                this.myBaptism.first_contact_with &&
                this.myBaptism.appointment &&
                this.myBaptism.registered &&
                this.myBaptism.signed &&
                this.myBaptism.docs_ready &&
                this.myBaptism.docs_where &&
                this.myBaptism.text &&
                this.myBaptism.processed
            )
        },
        prepareBaptismForm() {
            const record = __.cloneDeep(this.myBaptism.data())
            record.dob = formatDateValue(record.dob)
            record.first_contact_on = formatDateValue(record.first_contact_on)
            record.dimissorial_requested = formatDateValue(record.dimissorial_requested)
            record.dimissorial_received = formatDateValue(record.dimissorial_received)
            record.appointment = formatDateTimeValue(record.appointment)

            return record
        },
        saveBaptism() {
            this.myBaptism
                .transform(() => this.prepareBaptismForm())
                .patch(route('baptisms.update', { modelId: this.myBaptism.id }), {
                    errorBag: 'updateBaptism',
                })
        },
        deleteBaptism() {
            if (
                !confirm(
                    'Willst du diese Taufe wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('baptisms.destroy', { modelId: this.myBaptism.id }))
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
</style>
