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
    <div v-if="hasDownload">
        <div class="dropdown">
            <button
                id="liturgySheetDownloadButton"
                class="btn btn-secondary dropdown-toggle"
                type="button"
                data-bs-toggle="dropdown"
                aria-haspopup="true"
                aria-expanded="false"
                title="Dokumente herunterladen"
            >
                <span class="mdi mdi-download me-lg-1" />
                <span class="d-none d-lg-inline">Herunterladen</span>
            </button>
            <div
                class="dropdown-menu dropdown-menu-end"
                aria-labelledby="liturgySheetDownloadButton"
            >
                <div
                    v-for="sheet in downloadableSheets"
                    :key="sheet.key"
                >
                    <LiturgySheetLink
                        :service="service"
                        :sheet="sheet"
                        @open="openDialog(sheet.key)"
                    />
                </div>
            </div>
        </div>

        <template
            v-for="sheet in downloadableSheets"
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
import Modal from '../../Ui/modals/Modal.vue'
import LiturgySheetLink from './LiturgySheetLink.vue'
import FullTextLiturgySheetConfiguration from '../LiturgySheets/FullTextLiturgySheetConfiguration.vue'
import A4WordSpecificLiturgySheetConfiguration from '../LiturgySheets/A4WordSpecificLiturgySheetConfiguration.vue'
import SongPPTLiturgySheetConfiguration from '../LiturgySheets/SongPPTLiturgySheetConfiguration.vue'
import SongSheetLiturgySheetConfiguration from '../LiturgySheets/SongSheetLiturgySheetConfiguration.vue'
import SBLiturgySheetConfiguration from '../LiturgySheets/SBLiturgySheetConfiguration.vue'
import SongMailLiturgySheetDialog from '../LiturgySheets/SongMailLiturgySheetDialog.vue'
import AIPromptLiturgySheetDialog from '../LiturgySheets/AIPromptLiturgySheetDialog.vue'

export default {
    name: 'LiturgySheetDownloadButton',
    components: {
        Modal,
        LiturgySheetLink,
        FullTextLiturgySheetConfiguration,
        SongPPTLiturgySheetConfiguration,
        A4WordSpecificLiturgySheetConfiguration,
        SongSheetLiturgySheetConfiguration,
        SBLiturgySheetConfiguration,
        SongMailLiturgySheetDialog,
        AIPromptLiturgySheetDialog,
    },
    props: {
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        sheets: {
            /** @type {import('vue').PropType<Record<string, import('../Types/LiturgyEditorTypes').LiturgySheet>>} */
            type: Object,
            required: true,
        },
        blockCount: {
            type: Number,
            default: 0,
        },
        showPrivileged: {
            type: Boolean,
            default: true,
        },
    },
    data() {
        return {
            dialogs: /** @type {Record<string, boolean>} */ (
                this['createDialogs']?.(this.sheets) ?? {}
            ),
        }
    },
    computed: {
        /**
         * Gibt die herunterladbaren Blätter zurück.
         *
         * @returns {import('../Types/LiturgyEditorTypes').LiturgySheet[]} Verfügbare Blätter.
         */
        downloadableSheets() {
            return Object.values(this.sheets).filter(
                (sheet) => this.showPrivileged || !sheet.privileged,
            )
        },
        /**
         * Gibt an, ob der Download-Button angezeigt wird.
         *
         * @returns {boolean} Ob Downloads verfügbar sind.
         */
        hasDownload() {
            return this.blockCount > 0 && this.downloadableSheets.length > 0
        },
    },
    watch: {
        sheets(newSheets) {
            const newDialogs = this.createDialogs(newSheets)
            Object.keys(this.dialogs).forEach((key) => {
                if (Object.prototype.hasOwnProperty.call(newDialogs, key))
                    newDialogs[key] = this.dialogs[key] ?? false
            })
            this.dialogs = newDialogs
        },
    },
    methods: {
        /**
         * Erzeugt die Dialogzustände für alle konfigurierbaren Blätter.
         *
         * @param {Record<string, import('../Types/LiturgyEditorTypes').LiturgySheet>} sheets Verfügbare Blätter.
         * @returns {Record<string, boolean>} Initiale Dialogzustände.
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
         * Öffnet den Konfigurationsdialog eines Blatts.
         *
         * @param {string} key Schlüssel des Blatts.
         * @returns {void}
         */
        openDialog(key) {
            this.$nextTick(() => {
                this.dialogs[key] = true
            })
        },
        /**
         * Löst den Download des konfigurierten Blatts aus.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgySheet} sheet Herunterzuladendes Blatt.
         * @returns {void}
         */
        downloadConfiguredSheet(sheet) {
            const form = /** @type {HTMLFormElement | null} */ (
                document.getElementById('frm' + sheet.key)
            )
            form?.submit()
            this.dialogs[sheet.key] = false
        },
        /**
         * Verarbeitet das Schließen eines Konfigurationsdialogs.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgySheet} sheet Blatt des Dialogs.
         * @returns {void}
         */
        handleDialogClose(sheet) {
            if (sheet.configurationCloseOnly) {
                this.dialogs[sheet.key] = false
                return
            }

            this.downloadConfiguredSheet(sheet)
        },
        /**
         * Ermittelt den Titel eines Konfigurationsdialogs.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgySheet} sheet Blatt des Dialogs.
         * @returns {string} Dialogtitel.
         */
        dialogTitle(sheet) {
            if (sheet.configurationCloseOnly) return sheet.title || ''
            return (sheet.title || '') + ' herunterladen'
        },
        /**
         * Ermittelt die Beschriftung des Dialogbuttons.
         *
         * @param {import('../Types/LiturgyEditorTypes').LiturgySheet} sheet Blatt des Dialogs.
         * @returns {string} Beschriftung.
         */
        dialogCloseButtonLabel(sheet) {
            if (sheet.configurationCloseOnly) return 'Schließen'
            return 'Herunterladen'
        },
    },
}
</script>

<style scoped></style>
