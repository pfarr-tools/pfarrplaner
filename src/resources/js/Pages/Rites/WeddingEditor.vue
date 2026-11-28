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
                @click.prevent="saveWedding"
                title="Speichern"
            >
                <span class="d-inline d-md-none mdi mdi-content-save"></span>
                <span class="d-none d-md-inline">Speichern</span></button
            >&nbsp;
            <button
                class="btn btn-danger"
                @click.prevent="deleteWedding"
                title="Löschen"
            >
                <span class="d-inline d-md-none mdi mdi-delete"></span>
                <span class="d-none d-md-inline">Löschen</span>
            </button>
        </template>
        <template #tab-headers>
            <tab-headers>
                <tab-header
                    title="Brautpaar"
                    id="home"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="permissionChecks()"
                />
                <tab-header
                    title="Vorbereitung"
                    id="prep"
                    :active-tab="activeTab"
                    :is-checked-item="true"
                    :check-value="prepChecks()"
                />
                <tab-header
                    title="Dateien"
                    id="attachments"
                    :active-tab="activeTab"
                    :count="myWedding.attachments.length"
                />
            </tab-headers>
        </template>
        <tabs>
            <tab
                id="home"
                :active-tab="activeTab"
            >
                <div class="row">
                    <div
                        v-for="spouseIndex in [1, 2]"
                        class="col-md-6"
                    >
                        <form-input
                            :name="spouseKey(spouseIndex, 'name')"
                            label="Name"
                            v-model="myWedding[spouseKey(spouseIndex, 'name')]"
                        />
                        <form-group label="Zu verwendendes Pronomen">
                            <div>
                                <div
                                    class="form-check-inline"
                                    v-for="(pronounSet, pronounSetIndex) in pronounSets"
                                    :key="'pronouns_' + pronounSet.key"
                                >
                                    <label class="form-check-label">
                                        <input
                                            type="radio"
                                            class="form-check-input"
                                            v-model="myWedding['pronoun_set' + spouseIndex]"
                                            :value="pronounSet.key"
                                        />{{ pronounSet.label }}
                                    </label>
                                </div>
                            </div>
                        </form-group>
                        <form-input
                            :name="spouseKey(spouseIndex, 'birth_name')"
                            label="Evtl. Geburtsname"
                            v-model="myWedding[spouseKey(spouseIndex, 'birth_name')]"
                        />
                        <form-input
                            :name="spouseKey(spouseIndex, 'phone')"
                            label="Telefon"
                            v-model="myWedding[spouseKey(spouseIndex, 'phone')]"
                        />
                        <form-input
                            :name="spouseKey(spouseIndex, 'email')"
                            label="E-Mailadresse"
                            v-model="myWedding[spouseKey(spouseIndex, 'email')]"
                        />
                        <form-check
                            :name="spouseKey(spouseIndex, 'needs_dimissorial')"
                            label="Dimissoriale benötigt"
                            v-model="myWedding[spouseKey(spouseIndex, 'needs_dimissorial')]"
                        />
                        <div v-if="myWedding[spouseKey(spouseIndex, 'needs_dimissorial')]">
                            <form-input
                                :name="spouseKey(spouseIndex, 'dimissorial_issuer')"
                                label="Zuständiges Pfarramt"
                                :is-checked-item="true"
                                v-model="myWedding[spouseKey(spouseIndex, 'dimissorial_issuer')]"
                            />
                            <form-date-picker
                                :name="spouseKey(spouseIndex, 'dimissorial_requested')"
                                v-model="myWedding[spouseKey(spouseIndex, 'dimissorial_requested')]"
                                :is-checked-item="true"
                                label="Dimissoriale beantragt am"
                            />
                            <form-date-picker
                                :name="spouseKey(spouseIndex, 'dimissorial_received')"
                                v-model="myWedding[spouseKey(spouseIndex, 'dimissorial_received')]"
                                :is-checked-item="true"
                                label="Dimissoriale erhalten am"
                            />
                            <div>
                                <dimissorial-url
                                    :url="myWedding['spouse' + spouseIndex + 'DimissorialUrl']"
                                />
                            </div>
                        </div>
                    </div>
                </div>
                <fieldset>
                    <legend>Genehmigung</legend>
                    <form-selectize
                        name="needs_permission"
                        v-model="permissionState"
                        :options="permissionItems"
                        :settings="{ searchField: ['name'] }"
                    />
                    <div
                        v-if="permissionState != 0"
                        class="row"
                        :key="permissionState"
                    >
                        <div class="col-md-6">
                            <form-date-picker
                                name="permission_requested"
                                v-model="myWedding.permission_requested"
                                :is-checked-item="true"
                                label="Genehmigung beantragt"
                            />
                        </div>
                        <div class="col-md-6">
                            <form-date-picker
                                name="permission_received"
                                v-model="myWedding.permission_received"
                                :is-checked-item="true"
                                label="Genehmigung erhalten"
                            />
                        </div>
                    </div>
                </fieldset>
            </tab>
            <tab
                id="prep"
                :active-tab="activeTab"
            >
                <fake-table
                    :columns="[2, 2, 2, 3, 3]"
                    :headers="['Datum', 'Uhrzeit', 'Ort', $page.props.labels.pastor, '']"
                    collapsed-header="Bestattung"
                >
                    <div class="row p-1">
                        <div class="col-md-2">
                            {{ moment(myWedding.service.date).format('DD.MM.YYYY') }}
                        </div>
                        <div class="col-md-2">{{ myWedding.service.timeText }}</div>
                        <div class="col-md-2">{{ myWedding.service.locationText }}</div>
                        <div class="col-md-3">
                            <participants :participants="myWedding.service.pastors"></participants>
                        </div>
                        <div class="col-md-3 text-end">
                            <inertia-link
                                :href="route('service.edit', wedding.service.slug)"
                                title="Gottesdienst bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-pencil"></span>
                                <span class="d-none d-md-inline">Gottesdienst</span>
                            </inertia-link>
                            <inertia-link
                                :href="route('liturgy.editor', wedding.service.slug)"
                                title="Liturgie bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-view-list"></span>
                                <span class="d-none d-md-inline">Liturgie</span>
                            </inertia-link>
                            <inertia-link
                                :href="route('service.sermon.editor', wedding.service.slug)"
                                title="Predigt bearbeiten"
                                class="btn btn-light"
                            >
                                <span class="mdi mdi-microphone"></span>
                                <span class="d-none d-md-inline">Predigt</span>
                            </inertia-link>
                        </div>
                    </div>
                </fake-table>
                <hr />
                <fieldset id="fsPrep">
                    <legend>Traugespräch</legend>
                    <form-date-picker
                        label="Traugespräch"
                        :is-checked-item="true"
                        name="appointment"
                        v-model="myWedding.appointment"
                        :config="myDateTimePickerConfig"
                    />
                    <form-bible-reference-input
                        name="text"
                        label="Trautext"
                        v-model="myWedding.text"
                        :is-checked-item="true"
                    />
                    <form-textarea
                        name="notes"
                        label="Notizen aus dem Traugespräch"
                        v-model="myWedding.notes"
                    />
                </fieldset>
                <fieldset>
                    <legend>Trauung</legend>
                    <form-textarea
                        name="music"
                        label="Musikalische Wünsche"
                        v-model="myWedding.music"
                    />
                    <form-input
                        name="gift"
                        label="Bibel/Buchgabe"
                        v-model="myWedding.gift"
                    />
                    <form-textarea
                        name="flowers"
                        label="Blumenschmuck"
                        v-model="myWedding.flowers"
                    />
                </fieldset>
                <fieldset>
                    <legend>Unterlagen</legend>
                    <form-group label="Format der Urkunde">
                        <div>
                            <div class="form-check-inline">
                                <label class="form-check-label">
                                    <input
                                        type="radio"
                                        class="form-check-input"
                                        v-model="myWedding.docs_format"
                                        value="0"
                                    />
                                    Urkunde klein (für Familienstammbuch)
                                </label>
                            </div>
                            <div class="form-check-inline">
                                <label class="form-check-label">
                                    <input
                                        type="radio"
                                        class="form-check-input"
                                        v-model="myWedding.docs_format"
                                        value="1"
                                    />
                                    Urkunde A4
                                </label>
                            </div>
                        </div>
                    </form-group>
                    <div
                        v-if="!hasRegistrationForm"
                        class="mb-3"
                    >
                        <p>
                            Wenn das Anmeldeformular in AHAS Online erstellt wurde, kannst du es
                            hier hochladen:
                        </p>
                        <form-file-uploader
                            :single="true"
                            :parent="myWedding"
                            :upload-route="route('wedding.attach', this.myWedding.id)"
                            title="Anmeldeformular"
                            v-model="myWedding.attachments"
                        />
                    </div>
                    <div v-else>
                        <checked-process-item
                            check="1"
                            positive="Anmeldedaten aufgenommen und Anmeldeformular erstellt"
                        />
                        <form-check
                            label="Anmeldung unterschrieben"
                            v-model="myWedding.signed"
                            name="signed"
                            :is-checked-item="true"
                        />
                        <form-check
                            label="Urkunden erstellt"
                            v-model="myWedding.docs_ready"
                            name="ready"
                            :is-checked-item="true"
                        />
                        <form-input
                            label="Urkunden hinterlegt"
                            v-model="myWedding.docs_where"
                            name="docs_where"
                            class="mt-3"
                            help="Wo sind die Unterlagen hinterlegt?"
                            :is-checked-item="true"
                        />
                    </div>

                    <form-check
                        name="processed"
                        label="Kirchenbucheintrag abgeschlossen"
                        v-model="myWedding.processed"
                        is-checked-item
                    />
                </fieldset>
            </tab>
            <tab
                id="attachments"
                :active-tab="activeTab"
            >
                <fieldset>
                    <legend>Angehängte Dateien</legend>
                    <attachment-list
                        v-model="myWedding.attachments"
                        delete-route-name="wedding.detach"
                        :parent-object="myWedding"
                        parent-type="wedding"
                        :upload-route="route('wedding.attach', myWedding.id)"
                        chunk-upload-route="/api/attachment-uploads"
                        :chunk-target="{
                            target_type: 'App\\Models\\Rites\\Wedding',
                            target_id: myWedding.id,
                        }"
                        :key="myWedding.attachments.length"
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
            </tab>
        </tabs>
    </admin-layout>
</template>

<script>
import { useForm } from '@inertiajs/vue3'
import __ from 'lodash'
import AutoSaveNotice from '../../components/RiteEditors/AutoSaveNotice.vue'
import { clearRiteDraft, getRiteDraft, saveRiteDraft } from '../../helpers/riteAutoSave'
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
import FormRadioGroup from '../../components/Ui/forms/FormRadioGroup.vue'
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
 * Prepares a wedding record for editing.
 * @param {Object} wedding Wedding record.
 * @returns {Object} Formatted wedding form data.
 */
function formatWeddingForForm(wedding) {
    const formData = __.cloneDeep(wedding)
    formData.attachments = formData.attachments || []
    formData.docs_format = formData.docs_format || 0
    formData.needs_permission = formData.needs_permission || 0
    formData.appointment = formatDateTimeValue(formData.appointment)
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
        formData[item] = formatDateValue(formData[item])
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
        FormRadioGroup,
        FormDatePicker,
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
    computed: {
        autoSaveSnapshot() {
            return JSON.stringify(this.prepareWeddingForm())
        },
        hasRegistrationForm() {
            var found = false
            this.myWedding.attachments.forEach((attachment) => {
                found = found || attachment.title == 'Anmeldeformular'
            })
            return found
        },
    },
    props: ['wedding', 'tab', 'pronounSets'],
    data() {
        const myWedding = useForm(formatWeddingForForm(this.wedding))
        const autoSaveDraft = getRiteDraft('weddings', this.wedding.id)

        return {
            myWedding: myWedding,
            autoSaveDraft,
            autoSaveDraftHandled: !autoSaveDraft,
            autoSaveTimer: null,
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
        window.clearTimeout(this.autoSaveTimer)
        if (this.hasUnsavedChanges) this.persistAutoSaveDraft(this.autoSaveSnapshot)
    },
    methods: {
        persistAutoSaveDraft(snapshot) {
            const data = JSON.parse(snapshot)
            saveRiteDraft('weddings', this.myWedding.id, data)
            this.autoSaveDraft = { data, updatedAt: new Date().toISOString() }
        },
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
            window.clearTimeout(this.autoSaveTimer)
            this.autoSaveTimer = window.setTimeout(() => this.syncAutoSave(snapshot), 1000)
        },
        async syncAutoSave(snapshot) {
            if (this.autoSavePending) {
                this.autoSaveQueued = true
                return
            }
            this.autoSavePending = true
            try {
                await window.axios.patch(
                    window.route('weddings.update', this.myWedding.id),
                    {
                        ...JSON.parse(snapshot),
                        _autosave: true,
                    },
                    { timeout: 10000 },
                )
                if (clearRiteDraft('weddings', this.myWedding.id, snapshot)) {
                    this.autoSaveDraft = null
                    this.hasUnsavedChanges = false
                    this.autoSaveStatus = 'Alle Änderungen gespeichert.'
                }
            } catch (error) {
                this.autoSaveStatus =
                    'Änderungen sind auf diesem Gerät gesichert; Synchronisierung fehlgeschlagen.'
                if (!error.response && window.navigator.onLine) {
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
        retryAutoSave() {
            if (!this.autoSaveDraftHandled || !this.autoSaveDraft) return
            this.syncAutoSave(JSON.stringify(this.autoSaveDraft.data))
        },
        restoreAutoSaveDraft() {
            if (!this.autoSaveDraft) return
            this.autoSaveDraftHandled = true
            const restored = formatWeddingForForm({
                ...this.myWedding.data(),
                ...this.autoSaveDraft.data,
            })
            Object.keys(restored).forEach((key) => {
                if (!['id', 'attachments'].includes(key)) this.myWedding[key] = restored[key]
            })
            this.permissionState = restored.needs_permission || 0
            this.myWedding.clearErrors()
            this.autoSaveStatus = 'Entwurf wiederhergestellt.'
        },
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
            var check = true
            if (this.myWedding.spouse1_needs_dimissorial)
                check = check && this.myWedding.spouse1_dimissorial_received
            if (this.myWedding.spouse2_needs_dimissorial)
                check = check && this.myWedding.spouse2_dimissorial_received
            if (this.permissionState != 0) check = check && this.myWedding.permission_received
            return check
        },
        spouseName(index) {
            var name = this.myWedding['spouse' + index + '_name'].split(', ')
            return name[1] + ' ' + name[0]
        },
        spouseKey(index, key) {
            return 'spouse' + index + '_' + key
        },
        prepareWeddingForm() {
            const result = {
                ...__.cloneDeep(this.myWedding.data()),
                needs_permission: this.permissionState,
                service: this.myWedding.service.id,
            }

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
            result.appointment = formatDateTimeValue(result.appointment)

            return result
        },
        saveWedding() {
            this.myWedding
                .transform(() => this.prepareWeddingForm())
                .patch(route('weddings.update', this.myWedding.id), {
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
            this.$inertia.delete(route('weddings.destroy', this.myWedding.id), this.myWedding)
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
