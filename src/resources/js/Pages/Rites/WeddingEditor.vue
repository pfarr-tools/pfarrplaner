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
    <admin-layout :title="'Trauung von ' + spouseName(1) + ' &amp; ' + spouseName(2)">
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
                @click.prevent="saveWedding"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" />
                <span class="d-none d-md-inline">Speichern</span></button
            >&nbsp;
            <button
                class="btn btn-danger"
                title="Löschen"
                @click.prevent="deleteWedding"
            >
                <span class="d-inline d-md-none mdi mdi-delete" />
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    title="Brautpaar"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="Number(permissionChecks())"
                />
                <TabHeader
                    id="prep"
                    title="Vorbereitung"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="Number(prepChecks())"
                />
                <TabHeader
                    id="attachments"
                    title="Dateien"
                    :active-tab="activeTab"
                    :count="myWedding.attachments.length"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <div class="row">
                    <div
                        v-for="spouseIndex in [1, 2]"
                        :key="spouseIndex"
                        class="col-md-6"
                    >
                        <FormInput
                            :model-value="spouseFields[spouseKey(spouseIndex, 'name')] ?? null"
                            :name="spouseKey(spouseIndex, 'name')"
                            label="Name"
                            @update:model-value="
                                setSpouseField(spouseKey(spouseIndex, 'name'), $event)
                            "
                        />
                        <FormGroup label="Zu verwendendes Pronomen">
                            <div>
                                <div
                                    v-for="pronounSet in typedPronounSets"
                                    :key="'pronouns_' + pronounSet.key"
                                    class="form-check-inline"
                                >
                                    <label class="form-check-label">
                                        <input
                                            v-model="spouseFields['pronoun_set' + spouseIndex]"
                                            type="radio"
                                            class="form-check-input"
                                            :value="pronounSet.key"
                                        />{{ pronounSet.label }}
                                    </label>
                                </div>
                            </div>
                        </FormGroup>
                        <FormInput
                            :model-value="
                                spouseFields[spouseKey(spouseIndex, 'birth_name')] ?? null
                            "
                            :name="spouseKey(spouseIndex, 'birth_name')"
                            label="Evtl. Geburtsname"
                            @update:model-value="
                                setSpouseField(spouseKey(spouseIndex, 'birth_name'), $event)
                            "
                        />
                        <FormInput
                            :model-value="spouseFields[spouseKey(spouseIndex, 'phone')] ?? null"
                            :name="spouseKey(spouseIndex, 'phone')"
                            label="Telefon"
                            @update:model-value="
                                setSpouseField(spouseKey(spouseIndex, 'phone'), $event)
                            "
                        />
                        <FormInput
                            :model-value="spouseFields[spouseKey(spouseIndex, 'email')] ?? null"
                            :name="spouseKey(spouseIndex, 'email')"
                            label="E-Mailadresse"
                            @update:model-value="
                                setSpouseField(spouseKey(spouseIndex, 'email'), $event)
                            "
                        />
                        <FormCheck
                            v-model="spouseFields[spouseKey(spouseIndex, 'needs_dimissorial')]"
                            :name="spouseKey(spouseIndex, 'needs_dimissorial')"
                            label="Dimissoriale benötigt"
                        />
                        <div v-if="spouseFields[spouseKey(spouseIndex, 'needs_dimissorial')]">
                            <FormInput
                                :model-value="
                                    spouseFields[spouseKey(spouseIndex, 'dimissorial_issuer')] ??
                                    null
                                "
                                :name="spouseKey(spouseIndex, 'dimissorial_issuer')"
                                label="Zuständiges Pfarramt"
                                :is-checked-item="true"
                                @update:model-value="
                                    setSpouseField(
                                        spouseKey(spouseIndex, 'dimissorial_issuer'),
                                        $event,
                                    )
                                "
                            />
                            <FormDatePicker
                                :model-value="
                                    spouseFields[spouseKey(spouseIndex, 'dimissorial_requested')] ??
                                    null
                                "
                                :name="spouseKey(spouseIndex, 'dimissorial_requested')"
                                :is-checked-item="true"
                                label="Dimissoriale beantragt am"
                                @update:model-value="
                                    setSpouseField(
                                        spouseKey(spouseIndex, 'dimissorial_requested'),
                                        $event,
                                    )
                                "
                            />
                            <FormDatePicker
                                :model-value="
                                    spouseFields[spouseKey(spouseIndex, 'dimissorial_received')] ??
                                    null
                                "
                                :name="spouseKey(spouseIndex, 'dimissorial_received')"
                                :is-checked-item="true"
                                label="Dimissoriale erhalten am"
                                @update:model-value="
                                    setSpouseField(
                                        spouseKey(spouseIndex, 'dimissorial_received'),
                                        $event,
                                    )
                                "
                            />
                            <div>
                                <DimissorialUrl :url="dimissorialUrl(spouseIndex)" />
                            </div>
                        </div>
                    </div>
                </div>
                <fieldset>
                    <legend>Genehmigung</legend>
                    <FormSelectize
                        v-model="permissionState"
                        name="needs_permission"
                        :options="permissionItems"
                        :settings="{ searchField: ['name'] }"
                    />
                    <div
                        v-if="permissionState != 0"
                        :key="permissionState"
                        class="row"
                    >
                        <div class="col-md-6">
                            <FormDatePicker
                                v-model="myWedding.permission_requested"
                                name="permission_requested"
                                :is-checked-item="true"
                                label="Genehmigung beantragt"
                            />
                        </div>
                        <div class="col-md-6">
                            <FormDatePicker
                                v-model="myWedding.permission_received"
                                name="permission_received"
                                :is-checked-item="true"
                                label="Genehmigung erhalten"
                            />
                        </div>
                    </div>
                </fieldset>
            </Tab>
            <Tab
                id="prep"
                :active-tab="activeTab"
            >
                <FakeTable
                    :columns="[2, 2, 2, 3, 3]"
                    :headers="['Datum', 'Uhrzeit', 'Ort', labels.pastor, '']"
                    collapsed-header="Bestattung"
                >
                    <div class="row p-1">
                        <div class="col-md-2">
                            {{ moment(myWedding.service.date).format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-2">
                            {{ myWedding.service.timeText }}
                        </div>
                        <div class="col-md-2">
                            {{ myWedding.service.locationText }}
                        </div>
                        <div class="col-md-3">
                            <Participants :participants="myWedding.service.pastors" />
                        </div>
                        <div class="col-md-3 text-end">
                            <inertia-link
                                :href="route('service.edit', { service: weddingService.slug })"
                                title="Gottesdienst bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-pencil" />
                                <span class="d-none d-md-inline">Gottesdienst</span>
                            </inertia-link>
                            <inertia-link
                                :href="route('liturgy.editor', { service: weddingService.slug })"
                                title="Liturgie bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-view-list" />
                                <span class="d-none d-md-inline">Liturgie</span>
                            </inertia-link>
                            <inertia-link
                                :href="
                                    route('service.sermon.editor', { service: weddingService.slug })
                                "
                                title="Predigt bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-microphone" />
                                <span class="d-none d-md-inline">Predigt</span>
                            </inertia-link>
                        </div>
                    </div>
                </FakeTable>
                <hr />
                <fieldset id="fsPrep">
                    <legend>Traugespräch</legend>
                    <FormDatePicker
                        v-model="myWedding.appointment"
                        label="Traugespräch"
                        :is-checked-item="true"
                        name="appointment"
                        :config="myDateTimePickerConfig"
                    />
                    <FormBibleReferenceInput
                        v-model="myWedding.text"
                        name="text"
                        label="Trautext"
                        :is-checked-item="true"
                    />
                    <FormTextarea
                        v-model="myWedding.notes"
                        name="notes"
                        label="Notizen aus dem Traugespräch"
                    />
                </fieldset>
                <fieldset>
                    <legend>Trauung</legend>
                    <FormTextarea
                        v-model="myWedding.music"
                        name="music"
                        label="Musikalische Wünsche"
                    />
                    <FormInput
                        v-model="myWedding.gift"
                        name="gift"
                        label="Bibel/Buchgabe"
                    />
                    <FormTextarea
                        v-model="myWedding.flowers"
                        name="flowers"
                        label="Blumenschmuck"
                    />
                </fieldset>
                <fieldset>
                    <legend>Unterlagen</legend>
                    <FormGroup label="Format der Urkunde">
                        <div>
                            <div class="form-check-inline">
                                <label class="form-check-label">
                                    <input
                                        v-model="myWedding.docs_format"
                                        type="radio"
                                        class="form-check-input"
                                        value="0"
                                    />
                                    Urkunde klein (für Familienstammbuch)
                                </label>
                            </div>
                            <div class="form-check-inline">
                                <label class="form-check-label">
                                    <input
                                        v-model="myWedding.docs_format"
                                        type="radio"
                                        class="form-check-input"
                                        value="1"
                                    />
                                    Urkunde A4
                                </label>
                            </div>
                        </div>
                    </FormGroup>
                    <div
                        v-if="!hasRegistrationForm"
                        class="mb-3"
                    >
                        <p>
                            Wenn das Anmeldeformular in AHAS Online erstellt wurde, kannst du es
                            hier hochladen:
                        </p>
                        <FormFileUploader
                            v-model="myWedding.attachments"
                            :single="true"
                            :parent="myWedding"
                            :upload-route="route('wedding.attach', { wedding: myWedding.id })"
                            title="Anmeldeformular"
                        />
                    </div>
                    <div v-else>
                        <CheckedProcessItem
                            :check="true"
                            positive="Anmeldedaten aufgenommen und Anmeldeformular erstellt"
                        />
                        <FormCheck
                            v-model="myWedding.signed"
                            label="Anmeldung unterschrieben"
                            name="signed"
                            :is-checked-item="true"
                        />
                        <FormCheck
                            v-model="myWedding.docs_ready"
                            label="Urkunden erstellt"
                            name="ready"
                            :is-checked-item="true"
                        />
                        <FormInput
                            v-model="myWedding.docs_where"
                            label="Urkunden hinterlegt"
                            name="docs_where"
                            class="mt-3"
                            help="Wo sind die Unterlagen hinterlegt?"
                            :is-checked-item="true"
                        />
                    </div>

                    <FormCheck
                        v-model="myWedding.processed"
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
                    <AttachmentList
                        :key="myWedding.attachments.length"
                        v-model="myWedding.attachments"
                        delete-route-name="wedding.detach"
                        :parent-object="myWedding"
                        parent-type="wedding"
                        :upload-route="route('wedding.attach', { wedding: myWedding.id })"
                        chunk-upload-route="/api/attachment-uploads"
                        :chunk-target="{
                            target_type: 'App\\Models\\Rites\\Wedding',
                            target_id: myWedding.id,
                        }"
                    />
                </fieldset>
                <fieldset>
                    <legend>Hinweis</legend>
                    <div class="mt-2">
                        <small
                            >Das Anmeldeformular zur Trauung bitte nicht hier, sondern im Register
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
import Tab from '../../components/Ui/tabs/tab.vue'
import Tabs from '../../components/Ui/tabs/tabs.vue'
import TabHeaders from '../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../components/Ui/tabs/tabHeader.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import AttachmentList from '../../components/Ui/elements/AttachmentList.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'
import FormTextarea from '../../components/Ui/forms/FormTextarea.vue'
import CheckedProcessItem from '../../components/Ui/elements/CheckedProcessItem.vue'
import FormDatePicker from '../../components/Ui/forms/FormDatePicker.vue'
import FormFileUploader from '../../components/Ui/forms/FormFileUploader.vue'
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import DimissorialUrl from '../../components/RiteEditors/DimissorialUrl.vue'
import FormBibleReferenceInput from '../../components/Ui/forms/FormBibleReferenceInput.vue'
import FakeTable from '../../components/Ui/FakeTable.vue'
import Participants from '../../components/Calendar/Service/Participants.vue'

/**
 * Formats a date value for the wedding form.
 * @param {*} value Date value.
 * @returns {*} Formatted date value.
 */
function formatDateValue(value) {
    if (!value) return value
    if (typeof value === 'string' && moment(value, 'DD.MM.YYYY', true).isValid()) return value
    return moment(value).format('DD.MM.YYYY')
}

/**
 * Formats a date and time value for the wedding form.
 * @param {*} value Date and time value.
 * @returns {*} Formatted date and time value.
 */
function formatDateTimeValue(value) {
    if (!value) return value
    if (typeof value === 'string' && moment(value, 'DD.MM.YYYY HH:mm', true).isValid()) return value
    return moment(value).format('DD.MM.YYYY HH:mm')
}

/**
 * Bereitet eine Trauung für die Bearbeitung vor.
 *
 * @param {import('./Types/RiteTypes').WeddingFormData} wedding Trauungseintrag.
 * @returns {import('./Types/RiteTypes').WeddingFormData} Aufbereitete Formulardaten.
 */
function formatWeddingForForm(wedding) {
    const formData = __.cloneDeep(wedding)
    formData.attachments = formData.attachments || []
    formData.docs_format = formData.docs_format || 0
    formData.needs_permission = formData.needs_permission || 0
    formData.appointment = formatDateTimeValue(formData.appointment)
    const fields = /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (formData))
    ;[
        'permission_requested',
        'permission_received',
        'spouse1_dimissorial_requested',
        'spouse1_dimissorial_received',
        'spouse2_dimissorial_requested',
        'spouse2_dimissorial_received',
        'spouse1_dob',
        'spouse2_dob',
    ].forEach((item) => {
        fields[item] = formatDateValue(fields[item])
    })

    return formData
}

export default {
    name: 'WeddingEditor',
    components: {
        AutoSaveNotice,
        Participants,
        FakeTable,
        FormBibleReferenceInput,
        DimissorialUrl,
        FormSelectize,
        FormDatePicker,
        FormFileUploader,
        CheckedProcessItem,
        FormTextarea,
        FormCheck,
        AttachmentList,
        FormGroup,
        FormInput,
        Tab,
        TabHeader,
        TabHeaders,
        Tabs,
    },
    props: {
        wedding: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        tab: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        pronounSets: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const weddingData = /** @type {import('./Types/RiteTypes').WeddingFormData} */ (
            /** @type {unknown} */ (this.wedding)
        )
        const myWedding = useForm(formatWeddingForForm(weddingData))
        const baseUpdatedAt =
            typeof weddingData.updated_at === 'string' ? weddingData.updated_at : null
        const autoSaveDraft =
            /** @type {import('./Types/RiteTypes').RiteDraft<import('./Types/RiteTypes').WeddingFormData> | null} */ (
                getRiteDraft('weddings', /** @type {string | number} */ (this.wedding['id']))
            )

        return {
            myWedding: myWedding,
            autoSaveDraft,
            autoSaveDraftHandled: !autoSaveDraft,
            baseUpdatedAt,
            autoSaveTimer: /** @type {number | null} */ (null),
            autoSavePending: false,
            autoSaveQueued: false,
            autoSaveStatus: '',
            hasUnsavedChanges: false,
            activeTab: this.tab || 'home',
            myDateTimePickerConfig: {
                locale: 'de',
                format: 'DD.MM.YYYY HH:mm',
                showClear: true,
                sideBySide: true,
            },
            permissionState: myWedding.needs_permission || 0,
            permissionItems: [
                {
                    id: 0,
                    name: 'Für diese Trauung ist keine Genehmigung des Dekanatamts erforderlich',
                },
                {
                    id: 1,
                    name: 'Für diese Trauung ist eine Genehmigung des Dekanatamts erforderlich, weil ein Ehegatte keiner Kirche oder Religionsgemeinschaft angehört. (§5 Abs. 2b TrauO)',
                },
                {
                    id: 2,
                    name: 'Für diese Trauung ist eine Genehmigung des Dekanatamts erforderlich, weil mindestens ein Ehegatte geschieden ist. (§7 Abs. 2b TrauO)',
                },
                {
                    id: 3,
                    name: 'Für diese Trauung ist eine Genehmigung des Dekanatamts aus anderen Gründen erforderlich.',
                },
            ],
        }
    },
    computed: {
        /**
         * Liefert die Fürwort-Sets mit konkretem Elementtyp.
         *
         * @returns {import('./Types/RiteTypes').PronounSet[]} Fürwort-Sets.
         */
        typedPronounSets() {
            return /** @type {import('./Types/RiteTypes').PronounSet[]} */ (
                /** @type {unknown} */ (this.pronounSets)
            )
        },
        /**
         * Liefert den Gottesdienst der Trauung einschließlich seines Slugs.
         *
         * @returns {{ slug: string }} Gottesdienst der Trauung.
         */
        weddingService() {
            return /** @type {{ slug: string }} */ (
                /** @type {unknown} */ (this.wedding['service'])
            )
        },
        autoSaveSnapshot() {
            return JSON.stringify(this.prepareWeddingForm())
        },
        /**
         * Ermöglicht den dynamischen Zugriff auf die Felder der Ehepartner:innen.
         *
         * @returns {Record<string, string | number | null>} Formulardaten als Schlüssel-Wert-Zuordnung.
         */
        spouseFields() {
            return /** @type {Record<string, string | number | null>} */ (
                /** @type {unknown} */ (this.myWedding)
            )
        },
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
        hasRegistrationForm() {
            let found = false
            const attachments = /** @type {import('./Types/RiteTypes').RiteAttachment[]} */ (
                this.myWedding.attachments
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
            saveRiteDraft('weddings', this.myWedding.id, data)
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
                    window.route('weddings.update', { modelId: this.myWedding.id }),
                    buildRiteAutosavePayload(snapshot, this.baseUpdatedAt),
                    { timeout: 10000 },
                )
                this.baseUpdatedAt = updateRiteBaseTimestamp(response, this.baseUpdatedAt)
                if (clearRiteDraft('weddings', this.myWedding.id, snapshot)) {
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
            const restored = formatWeddingForForm({
                ...this.myWedding.data(),
                ...this.autoSaveDraft.data,
            })
            const form = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (this.myWedding)
            )
            const source = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ (restored)
            )
            Object.keys(restored).forEach((key) => {
                if (!['id', 'attachments'].includes(key)) form[key] = source[key]
            })
            this.permissionState = restored.needs_permission || 0
            this.myWedding.clearErrors()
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
                    'weddings',
                    this.myWedding.id,
                    JSON.stringify(this.autoSaveDraft.data),
                )
            }
            this.autoSaveDraft = null
            this.autoSaveDraftHandled = true
        },
        prepChecks() {
            return (
                this.myWedding.appointment &&
                this.myWedding.registered &&
                this.myWedding.signed &&
                this.myWedding.docs_ready &&
                this.myWedding.docs_where &&
                this.myWedding.text &&
                this.myWedding.processed
            )
        },
        permissionChecks() {
            let check = true
            if (this.myWedding.spouse1_needs_dimissorial)
                check = check && Boolean(this.myWedding.spouse1_dimissorial_received)
            if (this.myWedding.spouse2_needs_dimissorial)
                check = check && Boolean(this.myWedding.spouse2_dimissorial_received)
            if (Number(this.permissionState) !== 0)
                check = check && Boolean(this.myWedding.permission_received)
            return check
        },
        /**
         * Bildet den Anzeigenamen einer Ehepartner:in.
         *
         * @param {number} index Nummer der Ehepartner:in.
         * @returns {string} Anzeigename.
         */
        spouseName(index) {
            const name = /** @type {string} */ (
                this.spouseFields['spouse' + index + '_name']
            ).split(', ')
            return name[1] + ' ' + name[0]
        },
        /**
         * Liefert die Dimissoriale-URL einer Ehepartner:in als Zeichenkette.
         *
         * @param {number} index Nummer der Ehepartner:in.
         * @returns {string | null} Dimissoriale-URL, sofern vorhanden.
         */
        dimissorialUrl(index) {
            const value = this.spouseFields['spouse' + index + 'DimissorialUrl']
            return typeof value === 'string' ? value : null
        },
        /**
         * Bildet den Formularfeldnamen einer Ehepartner:in.
         *
         * @param {number} index Nummer der Ehepartner:in.
         * @param {string} key Feldname.
         * @returns {string} Formularfeldname.
         */
        spouseKey(index, key) {
            return 'spouse' + index + '_' + key
        },
        /**
         * Setzt einen Formularwert einer Ehepartner:in.
         *
         * @param {string} key Formularfeldname.
         * @param {string | number | null} value Neuer Feldwert.
         * @returns {void}
         */
        setSpouseField(key, value) {
            this.spouseFields[key] = value
        },
        /**
         * Bereitet die Formulardaten für das Speichern vor.
         *
         * @returns {Record<string, unknown>} Speicherbare Formulardaten.
         */
        prepareWeddingForm() {
            const result = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ ({
                    ...__.cloneDeep(this.myWedding.data()),
                    needs_permission: this.permissionState,
                    service: this.myWedding.service.id,
                })
            )

            ;[
                'permission_requested',
                'permission_received',
                'spouse1_dimissorial_requested',
                'spouse1_dimissorial_received',
                'spouse2_dimissorial_requested',
                'spouse2_dimissorial_received',
                'spouse1_dob',
                'spouse2_dob',
            ].forEach((item) => {
                result[item] = formatDateValue(result[item])
            })
            result['appointment'] = formatDateTimeValue(result['appointment'])

            return result
        },
        saveWedding() {
            this.myWedding
                .transform(() => this.prepareWeddingForm())
                .patch(route('weddings.update', { modelId: this.myWedding.id }), {
                    errorBag: 'updateWedding',
                })
        },
        deleteWedding() {
            if (
                !confirm(
                    'Willst du diese Trauung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('weddings.destroy', { modelId: this.myWedding.id }), {
                data: /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.myWedding.data())
                ),
            })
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
