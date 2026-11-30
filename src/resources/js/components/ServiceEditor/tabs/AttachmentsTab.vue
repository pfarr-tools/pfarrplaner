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
    <div class="attachments-tab">
        <h3>Angehängte Dateien</h3>
        <div>
            <AttachmentList
                v-model="myService.attachments"
                delete-route-name="service.detach"
                parent-type="service"
                parent-route-key="slug"
                :parent-object="myService"
                :upload-route="route('service.attach', { service: myService.slug })"
                chunk-upload-route="/api/attachment-uploads"
                :chunk-target="{ target_type: 'App\\Models\\Service', target_id: myService.id }"
                :auto-attachments="autoAttachments"
                @open-auto-attachment="openAutoAttachment"
            />
        </div>
        <template
            v-for="sheet in configurableLiturgySheets"
            :key="'dlg' + sheet.key"
        >
            <Modal
                v-if="dialogs[sheet.key]"
                :title="dialogTitle(sheet)"
                :allow-cancel="!sheet.configurationCloseOnly"
                :close-button-label="dialogCloseButtonLabel(sheet)"
                cancel-button-label="Abbrechen"
                @close="handleDialogClose(sheet)"
                @cancel="dialogs[sheet.key] = false"
            >
                <component
                    :is="sheet.configurationComponent"
                    :service="service"
                    :sheet="sheet"
                />
            </Modal>
        </template>
    </div>
</template>

<script>
import AttachmentList from '../../Ui/elements/AttachmentList.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import FormGroup from '../../Ui/forms/FormGroup.vue'
import Modal from '../../Ui/modals/Modal.vue'
import FullTextLiturgySheetConfiguration from '../../LiturgyEditor/LiturgySheets/FullTextLiturgySheetConfiguration.vue'
import SongPPTLiturgySheetConfiguration from '../../LiturgyEditor/LiturgySheets/SongPPTLiturgySheetConfiguration.vue'
import SongSheetLiturgySheetConfiguration from '../../LiturgyEditor/LiturgySheets/SongSheetLiturgySheetConfiguration.vue'
import SBLiturgySheetConfiguration from '../../LiturgyEditor/LiturgySheets/SBLiturgySheetConfiguration.vue'
import A4WordSpecificLiturgySheetConfiguration from '../../LiturgyEditor/LiturgySheets/A4WordSpecificLiturgySheetConfiguration.vue'
import SongMailLiturgySheetDialog from '../../LiturgyEditor/LiturgySheets/SongMailLiturgySheetDialog.vue'
import AIPromptLiturgySheetDialog from '../../LiturgyEditor/LiturgySheets/AIPromptLiturgySheetDialog.vue'
const axios = window.axios

/**
 * Gottesdienst mit den vom Anhang-Reiter verwendeten Feldern.
 *
 * @typedef {Object} ServiceWithAttachments
 * @property {string} slug Slug des Gottesdienstes.
 * @property {number|string} id Kennung des Gottesdienstes.
 * @property {import('../../Ui/elements/attachmentTypes').AttachmentRecord[]} attachments Anhänge.
 * @property {string} event_class Ereignistyp des Gottesdienstes.
 * @property {unknown[]} liturgy_blocks Liturgieblöcke des Gottesdienstes.
 * @property {string|null} [konfiapp_event_qr] QR-Code für Konfis.
 */

/**
 * Formulardaten der Anhangsliste.
 *
 * @typedef {Object} AttachmentFiles
 * @property {string[]} attachment_text Beschreibungstexte der Anhänge.
 * @property {Array<import('../../Ui/elements/attachmentTypes').AttachmentRecord|null>} attachments Anhänge der Liste.
 */

/**
 * Liefert die Liturgieblätter mit konkretem Elementtyp.
 *
 * @param {Record<string, unknown>} sheets Rohe Liturgieblätter aus den Props.
 * @returns {Record<string, import('../types').LiturgySheet>} Typisierte Liturgieblätter.
 */
function typedLiturgySheets(sheets) {
    return /** @type {Record<string, import('../types').LiturgySheet>} */ (
        /** @type {unknown} */ (sheets)
    )
}

export default {
    name: 'AttachmentsTab',
    components: {
        AttachmentList,
        Modal,
        FormGroup,
        FormInput,
        A4WordSpecificLiturgySheetConfiguration,
        FullTextLiturgySheetConfiguration,
        SongPPTLiturgySheetConfiguration,
        SongSheetLiturgySheetConfiguration,
        SBLiturgySheetConfiguration,
        SongMailLiturgySheetDialog,
        AIPromptLiturgySheetDialog,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        liturgySheets: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        files: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        offeringCertificate: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    emits: ['update:files'],
    data() {
        const createDialogs =
            /** @type {(sheets: Record<string, import('../types').LiturgySheet>) => Record<string, boolean>} */ (
                /** @type {unknown} */ (this['createDialogs'])
            )
        /** @type {ServiceWithAttachments} */
        const myService = /** @type {ServiceWithAttachments} */ (
            /** @type {unknown} */ (this.service)
        )
        return {
            myService,
            uploading: false,
            dialogs: createDialogs(typedLiturgySheets(this.liturgySheets)),
        }
    },
    computed: {
        downloadableLiturgySheets() {
            return Object.values(typedLiturgySheets(this.liturgySheets)).filter(
                (sheet) => sheet && !sheet.isNotAFile,
            )
        },
        configurableLiturgySheets() {
            return this.downloadableLiturgySheets.filter((sheet) => sheet.configurationComponent)
        },
        hasAutoAttachments() {
            return this.myService.event_class === 'service'
        },
        hasAnnouncements() {
            if (this.myService.event_class !== 'service') return false
            let found = false
            const attachments = this.myService.attachments || []
            attachments.forEach((attachment) => {
                found = found || attachment.title === 'Bekanntgaben'
            })
            for (const sheetKey in this.liturgySheets) {
                found = found || sheetKey === 'Schriftlesung und Abkündigungen'
            }
            return found
        },
        autoAttachments() {
            const attachments = []
            if (this.myService.liturgy_blocks.length > 0) {
                this.downloadableLiturgySheets.forEach((sheet) =>
                    attachments.push({
                        ...sheet,
                        size: 'Größe unbekannt',
                    }),
                )
            }
            if (this.myService.konfiapp_event_qr) {
                attachments.push({
                    key: 'konfiapp-qr',
                    title: 'QR-Code für Konfis',
                    extension: 'pdf',
                    size: 'ca. 50 kB',
                    icon: 'mdi mdi-file-pdf-box',
                    type: 'qr',
                })
            }
            if (!this.hasAnnouncements) {
                attachments.push({
                    key: 'announcements',
                    title: 'Bekanntgaben',
                    extension: 'docx',
                    size: 'ca. 20 kB',
                    icon: 'mdi mdi-file-word-box',
                    type: 'announcements',
                })
            }
            if (this.offeringCertificate) attachments.push(this.offeringCertificate)
            return attachments
        },
    },
    watch: {
        liturgySheets(newSheets) {
            const newDialogs = this.createDialogs(typedLiturgySheets(newSheets))
            Object.keys(this.dialogs).forEach((key) => {
                const dialogState = this.dialogs[key]
                if (
                    dialogState !== undefined &&
                    Object.prototype.hasOwnProperty.call(newDialogs, key)
                )
                    newDialogs[key] = dialogState
            })
            this.dialogs = newDialogs
        },
    },
    methods: {
        /**
         * Build the open/closed state for every configurable liturgy sheet.
         *
         * @param {Record<string, import('../types').LiturgySheet>} sheets Configured liturgy sheets.
         * @returns {Record<string, boolean>} Dialog state keyed by sheet key.
         */
        createDialogs(sheets) {
            /** @type {Record<string, boolean>} */
            const dialogs = {}
            Object.values(sheets).forEach((sheet) => {
                if (sheet.configurationComponent) dialogs[sheet.key] = false
            })
            return dialogs
        },
        /**
         * Open the configuration dialog for a sheet.
         *
         * @param {string} key Key of the liturgy sheet.
         */
        openDialog(key) {
            this.$nextTick(() => {
                this.dialogs[key] = true
            })
        },
        /**
         * Download a liturgy sheet, optionally after configuring it.
         *
         * @param {import('../types').DownloadableAttachment} sheet Sheet to download.
         */
        downloadSheet(sheet) {
            if (sheet.configurationPage) {
                this.$inertia.visit(
                    route('liturgy.configure', { service: this.myService.slug, key: sheet.key }),
                )
            } else {
                window.location.href = route('liturgy.download', {
                    service: this.myService.slug,
                    key: sheet.key,
                })
            }
        },
        /**
         * Submit the generated download form for a configured sheet.
         *
         * @param {import('../types').DownloadableAttachment} sheet Configured sheet.
         */
        downloadConfiguredSheet(sheet) {
            if (!sheet.key) return
            const form = /** @type {HTMLFormElement | null} */ (
                document.getElementById('frm' + sheet.key)
            )
            form?.submit()
            this.dialogs[sheet.key] = false
        },
        /**
         * Handle closing a sheet configuration dialog.
         *
         * @param {import('../types').DownloadableAttachment} sheet Configured sheet.
         */
        handleDialogClose(sheet) {
            if (sheet.configurationCloseOnly) {
                if (sheet.key) this.dialogs[sheet.key] = false
                return
            }

            this.downloadConfiguredSheet(sheet)
        },
        /**
         * Return the title of a sheet configuration dialog.
         *
         * @param {import('../types').DownloadableAttachment} sheet Configured sheet.
         * @returns {string} Dialog title.
         */
        dialogTitle(sheet) {
            const title = sheet.title ?? ''
            if (sheet.configurationCloseOnly) return title
            return title + ' herunterladen'
        },
        /**
         * Return the label of the dialog's primary action button.
         *
         * @param {import('../types').DownloadableAttachment} sheet Configured sheet.
         * @returns {string} Button label.
         */
        dialogCloseButtonLabel(sheet) {
            if (sheet.configurationCloseOnly) return 'Schließen'
            return 'Herunterladen'
        },
        downloadQR() {
            window.location.href = route('report.step', {
                report: 'KonfiAppQR',
                step: 'single',
                service: this.myService.id,
            })
        },
        downloadAnnouncements() {
            window.location.href = route('report.step', {
                report: 'Announcements',
                step: 'auto',
                service: this.myService.id,
            })
        },
        /**
         * Open an automatically generated attachment.
         *
         * @param {import('../types').ServiceAttachment} attachment Attachment to open.
         */
        openAutoAttachment(attachment) {
            if (attachment.type === 'qr') return this.downloadQR()
            if (attachment.type === 'announcements') return this.downloadAnnouncements()
            if (attachment.type === 'offering-certificate') {
                if (attachment.url) window.location.href = attachment.url
                return
            }
            if (attachment.configurationComponent && attachment.key)
                return this.openDialog(attachment.key)
            return this.downloadSheet(attachment)
        },
        newRow() {
            /** @type {AttachmentFiles} */
            const files = /** @type {AttachmentFiles} */ (/** @type {unknown} */ (this.files))
            this.$emit('update:files', {
                ...this.files,
                attachment_text: [...files.attachment_text, ''],
                attachments: [...files.attachments, null],
            })
            this.$forceUpdate()
        },
        /**
         * Detach an uploaded file from the service.
         *
         * @param {import('../types').ServiceAttachment} attachment Attachment to remove.
         * @param {number | string} _key Index of the attachment in the list.
         */
        deleteAttachment(attachment, _key) {
            if (!confirm('Willst du diese Datei wirklich löschen?')) return
            axios
                .delete(
                    route('service.detach', {
                        service: this.myService.slug,
                        attachment: attachment.id,
                    }),
                )
                .then((response) => {
                    this.myService.attachments = response.data
                })
        },
        /**
         * Upload a new attachment and add it to the service.
         *
         * @param {File} file File selected by the user.
         */
        upload(file) {
            let title = file.name
            title = title.substr(0, title.lastIndexOf('.'))
            title = title.charAt(0).toUpperCase() + title.slice(1)
            const description = window.prompt(
                'Bitte gib eine Beschreibung zu dieser Datei an.',
                title,
            )
            if (description === null) return
            title = description

            const fd = new FormData()
            fd.append('attachment_text[0]', title)
            fd.append('attachments[0]', file)

            this.uploading = true
            axios
                .post(route('service.attach', { service: this.myService.slug }), fd, {
                    headers: {
                        'Content-Type': 'multipart/form-data',
                    },
                })
                .then((response) => {
                    this.myService.attachments = response.data
                    this.uploading = false
                })
        },
    },
}
</script>

<style scoped>
.liturgy-sheet {
    width: 100%;
    text-align: left;
    margin-bottom: 0.25rem;
}

.liturgy-sheet small {
    padding-left: 15px;
}

.mdi-download {
    color: white;
    float: right;
}

.uploader {
    width: 100%;
    min-height: 50px;
}

.alert a.btn {
    text-decoration: none;
}
</style>
