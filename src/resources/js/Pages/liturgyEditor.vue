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
        :enable-control-sidebar="true"
        :title="title(service)"
        no-content-header
    >
        <template #navbar-left>
            <button
                v-if="service.isEditable"
                class="btn btn-secondary me-2"
                title="Ablaufelemente importieren"
                @click.prevent.stop="openImport"
            >
                <span class="mdi mdi-file-import-outline me-lg-1" />
                <span class="d-none d-lg-inline">Importieren</span>
            </button>
            <LiturgySheetDownloadButton
                class="me-2"
                :service="service"
                :sheets="templateMode ? {} : liturgySheets"
                :block-count="blockCount"
                :show-privileged="Boolean(service.isEditable)"
            />
            <span v-if="!templateMode">
                <a
                    v-if="service.isEditable"
                    class="btn btn-secondary"
                    title="Als Vorlage speichern"
                    @click.prevent.stop="saveAsTemplate"
                    ><span class="mdi mdi-file-plus me-lg-1" /><span class="d-none d-lg-inline"
                        >Als Vorlage speichern</span
                    ></a
                >&nbsp;
            </span>
            <span v-else>
                <SaveButton
                    v-if="service.isEditable"
                    @click="saveTemplate"
                    >Vorlage speichern</SaveButton
                >&nbsp;
                <a
                    class="btn btn-danger"
                    title="Vorlage löschen"
                    @click.prevent.stop="deleteTemplate"
                    ><span class="mdi mdi-delete me-lg-1" /><span class="d-none d-lg-inline"
                        >Löschen</span
                    ></a
                >
            </span>
            <slot name="toolbar" />
        </template>
        <template #navbar-right>
            <div class="d-flex align-items-center">
                <LiturgyMaterialsButton
                    class="me-2"
                    :service="service"
                />
                <div
                    v-if="service.isEditable"
                    class="btn-group calendar-mode-toggle"
                    role="group"
                    aria-label="Ansicht umschalten"
                >
                    <inertia-link
                        class="btn btn-outline-secondary"
                        :href="route('service.edit', [service.slug])"
                        title="Gottesdienst bearbeiten"
                    >
                        <span class="mdi mdi-pencil me-lg-1" />
                        <span class="d-none d-lg-inline">Bearbeiten</span>
                    </inertia-link>
                    <button
                        class="btn btn-secondary"
                        href="#"
                    >
                        <span class="mdi mdi-view-list me-lg-1" />
                        <span class="d-none d-lg-inline">Liturgie</span>
                    </button>
                    <inertia-link
                        class="btn btn-outline-secondary"
                        :href="route('service.sermon.editor', [service.slug])"
                        title="Liturgie anzeigen"
                    >
                        <span class="mdi mdi-microphone me-lg-1" />
                        <span class="d-none d-lg-inline">Predigt</span>
                    </inertia-link>
                    <inertia-link
                        v-if="service.slug && !templateMode"
                        class="btn btn-outline-secondary"
                        :href="route('service.ads', [service.slug])"
                        title="Werbung bearbeiten"
                    >
                        <span class="mdi mdi-bullhorn me-lg-1" />
                        <span class="d-none d-lg-inline">Werbung</span>
                    </inertia-link>
                </div>
            </div>
        </template>
        <template
            v-if="service.isEditable"
            #control-sidebar
        >
            <FormCheck
                v-model="$settings['liturgy_times_rounded']"
                label="Zeitangaben runden"
                @input="setLiturgyTimesRounded"
            />
            <FormInput
                :model-value="
                    typeof $settings['wpm'] === 'string' || typeof $settings['wpm'] === 'number'
                        ? $settings['wpm']
                        : null
                "
                class="mt-2"
                label="Sprechgeschwindigkeit"
                help="Wörter pro Minute"
                @input="setWPM"
                @update:model-value="$settings['wpm'] = $event"
            />
            <button
                class="btn btn-sm btn-primary"
                @click.prevent.stop="reloadPage"
            >
                Anwenden
            </button>
        </template>
        <div class="liturgy-editor-page">
            <LiturgyWorkspaceHeader
                :service="service"
                :template-mode="templateMode"
                :editable="Boolean(service.isEditable)"
                :block-count="blockCount"
            />
            <InfoPane
                v-if="!templateMode"
                :service="service"
                :show-materials-button="false"
                @info="infoWindow = true"
            />
            <TemplateInfoPane
                v-if="templateMode"
                v-model="myService"
            />
            <LiturgyTree
                v-if="service.isEditable"
                ref="liturgyTree"
                :service="service"
                :sheets="templateMode ? {} : liturgySheets"
                :agenda-mode="templateMode"
                :auto-focus-block="autoFocusBlock"
                :auto-focus-item="autoFocusItem"
                :ministries="ministries"
                :markers="markersForTree"
                @update-focus="updateFocus"
                @update-block-count="updateBlockCount"
            />
            <LiturgyViewer
                v-else
                :service="service"
                :sheets="templateMode ? {} : liturgySheets"
            />
        </div>
    </admin-layout>
</template>

<script>
import dayjs from 'dayjs'
import FormCheck from '../components/Ui/forms/FormCheck.vue'
import FormInput from '../components/Ui/forms/FormInput.vue'
import SaveButton from '../components/Ui/buttons/SaveButton.vue'
import InfoPane from '../components/LiturgyEditor/Pane/InfoPane.vue'
import TemplateInfoPane from '../components/TemplateEditor/Pane/InfoPane.vue'
import LiturgyTree from '../components/LiturgyEditor/Pane/LiturgyTree.vue'
import LiturgyViewer from '../components/LiturgyEditor/Pane/LiturgyViewer.vue'
import LiturgyMaterialsButton from '../components/LiturgyEditor/Elements/LiturgyMaterialsButton.vue'
import LiturgySheetDownloadButton from '../components/LiturgyEditor/Elements/LiturgySheetDownloadButton.vue'
import LiturgyWorkspaceHeader from '../components/LiturgyEditor/Pane/LiturgyWorkspaceHeader.vue'

/**
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').Service} Service
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet} LiturgySheet
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').Person} Person
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgyBlock} LiturgyBlock
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgyItem} LiturgyItem
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgyPageProps} LiturgyPageProps
 */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    components: {
        SaveButton,
        FormInput,
        FormCheck,
        InfoPane,
        TemplateInfoPane,
        LiturgyTree,
        LiturgyViewer,
        LiturgyMaterialsButton,
        LiturgySheetDownloadButton,
        LiturgyWorkspaceHeader,
    },
    props: {
        service: {
            /** @type {import('vue').PropType<Service>} */
            type: Object,
            required: true,
        },
        liturgySheets: {
            /** @type {import('vue').PropType<Record<string, LiturgySheet>>} */
            type: Object,

            /**
             * Liefert als Standardwert eine leere liturgische Information.
             */
            default: () => ({}),
        },
        autoFocusBlock: {
            type: String,
            default: null,
        },
        autoFocusItem: {
            type: String,
            default: null,
        },
        ministries: {
            /** @type {import('vue').PropType<Person[]>} */
            type: Array,

            /**
             * Liefert als Standardwert eine leere Markierungsliste.
             */
            default: () => [],
        },
        markers: {
            /** @type { import('vue').PropType<Record<string, unknown> | null> } */
            type: Object,
            default: null,
        },
        liturgyInfo: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        if (this.$settings['liturgy_times_rounded'] === undefined)
            this.$settings['liturgy_times_rounded'] = false
        if (this.$settings['wpm'] === undefined) this.$settings['wpm'] = 110

        return {
            blockIndex: /** @type {number | null} */ (null),
            itemIndex: /** @type {number | null} */ (null),
            element: /** @type {LiturgyItem | LiturgyBlock | null} */ (null),
            infoWindow: false,
            showModal: false,
            templateMode: !!this.service['isTemplate'],
            myService: this.service,
            blockCount: (this.service.liturgy_blocks || []).length,
        }
    },
    computed: {
        /**
         * Gibt die Markierungen in der vom Liturgiebaum erwarteten Form weiter.
         *
         * @returns {Record<string, unknown>} Markierungen des Gottesdienstes.
         */
        markersForTree() {
            return /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (this.markers))
        },
    },
    methods: {
        /**
         * Ermittelt den Seitentitel für Gottesdienst oder Vorlage.
         *
         * @param {Service} service Dargestellter Gottesdienst.
         * @returns {string} Seitentitel.
         */
        title(service) {
            if (this.templateMode) return 'Vorlage bearbeiten'
            return (
                'Liturgie für ' +
                dayjs(service.date).locale('de').format('DD.MM.YYYY') +
                ', ' +
                service.timeText
            )
        },
        /**
         * Übernimmt das fokussierte Ablaufelement aus dem Liturgiebaum.
         *
         * @param {number | null} blockIndex Index des Abschnitts.
         * @param {number | null} itemIndex Index des Elements im Abschnitt.
         * @param {LiturgyItem | LiturgyBlock | null} element Fokussiertes Element.
         * @returns {void}
         */
        updateFocus(blockIndex, itemIndex, element) {
            this.blockIndex = blockIndex
            this.itemIndex = itemIndex
            this.element = element
            this.showModal = true
        },
        /**
         * Aktualisiert die Anzahl der Abschnitte des Ablaufs.
         *
         * @param {number} blockCount Neue Anzahl der Abschnitte.
         * @returns {void}
         */
        updateBlockCount(blockCount) {
            this.blockCount = blockCount
        },
        /**
         * Speichert die Einstellung zum Runden der Zeitangaben.
         *
         * @returns {void}
         */
        setLiturgyTimesRounded() {
            const user = /** @type {LiturgyPageProps} */ (/** @type {unknown} */ (this.$page.props))
                .currentUser
            this.$inertia.post(
                route('setting.set', {
                    user: user.data.id,
                    key: 'liturgy_times_rounded',
                }),
                {
                    value: /** @type {boolean} */ (this.$settings['liturgy_times_rounded']),
                },
            )
            window.location.reload()
        },
        /**
         * Speichert die Sprechgeschwindigkeit des aktuellen Benutzers.
         *
         * @returns {void}
         */
        setWPM() {
            const user = /** @type {LiturgyPageProps} */ (/** @type {unknown} */ (this.$page.props))
                .currentUser
            this.$inertia.post(route('setting.set', { user: user.data.id, key: 'wpm' }), {
                value: /** @type {number} */ (this.$settings['wpm']),
            })
        },
        /**
         * Lädt die Seite nach geänderten Einstellungen neu.
         *
         * @returns {void}
         */
        reloadPage() {
            window.location.reload()
        },
        /**
         * Öffnet den Import-Dialog des Liturgiebaums.
         *
         * @returns {void}
         */
        openImport() {
            const tree = /** @type {{ openImportModal: () => void } | undefined} */ (
                /** @type {unknown} */ (this.$refs['liturgyTree'])
            )
            tree?.openImportModal()
        },
        /**
         * Speichert die Änderungen an der aktuellen Vorlage.
         *
         * @returns {void}
         */
        saveTemplate() {
            const payload =
                /** @type {Record<string, string | number | boolean | null | undefined>} */ (
                    /** @type {unknown} */ (this.myService)
                )
            this.$inertia.patch(route('template.update', [this.myService.id]), payload)
        },
        /**
         * Speichert den aktuellen Gottesdienst als neue Vorlage.
         *
         * @returns {void}
         */
        saveAsTemplate() {
            this.$inertia.post(
                route('template.saveAsTemplate', [this.service.id]),
                {},
                { preserveState: false },
            )
        },
        /**
         * Löscht die aktuelle Vorlage nach Rückfrage.
         *
         * @returns {void}
         */
        deleteTemplate() {
            if (!confirm('Willst du diese Vorlage wirklich unwiderruflich löschen?')) return
            this.$inertia.delete(route('template.destroy', [this.service.id]))
        },
    },
}
</script>
<style scoped>
.liturgy-editor-page {
    display: flex;
    flex-direction: column;
    gap: 0.6rem;
}
</style>
