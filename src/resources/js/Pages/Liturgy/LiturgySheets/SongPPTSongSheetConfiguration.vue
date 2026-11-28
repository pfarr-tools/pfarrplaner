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
    <liturgy-sheet-configuration-layout
        :title="sheetConfig.title || ''"
        :service="service"
        :sheet-config="sheetConfig"
    >
        <tab-headers>
            <tab-header
                id="colorscheme"
                active="1"
                title="Farbschema"
            />
            <tab-header
                id="layout"
                title="Layout"
            />
            <tab-header
                id="content"
                title="Inhalte"
            />
            <tab-header
                id="ads"
                title="Werbung"
            />
            <tab-header
                id="format"
                title="Ausgabeformat"
            />
        </tab-headers>
        <tabs>
            <tab
                id="colorscheme"
                active="1"
            >
                <input
                    type="hidden"
                    name="config[backgroundColor]"
                    v-model="myConfig.backgroundColor"
                />
                <form-selectize
                    label="Hintergrundfarbe für Folien mit Text"
                    v-model="myConfig.backgroundColor"
                    :options="myColorOptions"
                />
                <input
                    type="hidden"
                    name="config[backgroundColorEmpty]"
                    v-model="myConfig.backgroundColorEmpty"
                />
                <form-selectize
                    label="Hintergrundfarbe für Folien ohne Text"
                    v-model="myConfig.backgroundColorEmpty"
                    :options="myColorOptions"
                />
                <input
                    type="hidden"
                    name="config[textColor]"
                    v-model="myConfig.textColor"
                />
                <form-selectize
                    label="Textfarbe"
                    v-model="myConfig.textColor"
                    :options="myColorOptions"
                />
                <input
                    type="hidden"
                    name="config[verticalAlignment]"
                    v-model="myConfig.verticalAlignment"
                />
            </tab>
            <tab id="layout">
                <form-selectize
                    label="Vertikale Ausrichtung der Texte"
                    v-model="myConfig.verticalAlignment"
                    :options="myAlignmentOptions"
                />
                <form-input
                    label="Schrifgröße"
                    type="number"
                    v-model="myConfig.fontSize"
                />
            </tab>
            <tab id="content">
                <form-selectize
                    label="Folie zwischen den Elementen einfügen"
                    v-model="myConfig.slideBetweenElements"
                    name="config[slideBetweenElements]"
                    :options="[
                        { id: 'none', name: 'Keine' },
                        { id: 'empty', name: 'Leere Folie' },
                        { id: 'title', name: 'Titelfolie' },
                    ]"
                />
                <template v-if="myConfig.slideBetweenElements === 'title'">
                    <form-input
                        label="Titel der Titelfolie"
                        v-model="myConfig.titleSlideTitle"
                        name="config[titleSlideTitle]"
                    />
                    <form-input
                        label="Untertitel der Titelfolie"
                        v-model="myConfig.titleSlideSubtitle"
                        name="config[titleSlideSubtitle]"
                    />
                    <input
                        type="hidden"
                        name="config[titleSlideAttachmentId]"
                        v-model="myConfig.titleSlideAttachmentId"
                    />
                    <form-file-uploader
                        v-if="!titleSlideAttachments.length"
                        title="Titelfolie"
                        :single="true"
                        :upload-route="route('service.attach', [service.slug])"
                        chunk-upload-route="/api/attachment-uploads"
                        :chunk-target="{
                            target_type: 'App\\Models\\Service',
                            target_id: service.id,
                        }"
                        :presets="[titleSlidePreset]"
                        cut="ppt-title-slide"
                        @update:model-value="setTitleSlideAttachment"
                    />
                    <attachment-list
                        :model-value="titleSlideAttachments"
                        :prevent-empty-list-message="true"
                        delete-route-name="service.detach"
                        parent-type="service"
                        parent-route-key="slug"
                        :parent-object="service"
                        @update:model-value="setTitleSlideAttachment"
                    />
                </template>
                <form-check
                    label="Platzhalter für Jingle, Intro, ..."
                    v-model="myConfig.includeJingleAndIntro"
                    name="config[includeJingleAndIntro]"
                />
                <form-check
                    label="Mitwirkende anzeigen"
                    v-model="myConfig.includeCredits"
                    name="config[includeCredits]"
                />
                <hr />
                <form-check
                    label="Liederliste am Anfang"
                    v-model="myConfig.includeSongList"
                    name="config[includeSongList]"
                />
                <form-check
                    label="Hinweis auf Liederbuch vor jedem Lied"
                    v-model="myConfig.includeSongbookReference"
                    name="config[includeSongbookReference]"
                />
                <form-check
                    label="Wo möglich, Noten statt Text verwenden"
                    v-model="myConfig.renderMusic"
                    name="config[renderMusic]"
                />
                <form-check
                    label="QR-Code für digitales Liedblatt anzeigen"
                    v-model="myConfig.includeVirtualSongsheetQR"
                    name="config[includeVirtualSongsheetQR]"
                />
            </tab>
            <tab id="ads">
                <form-check
                    label="Veranstaltungswerbung am Anfang einfügen"
                    v-model="myConfig.includeAdLoopStart"
                    name="config[includeAdLoopStart]"
                />
                <form-check
                    label="Veranstaltungswerbung am Ende einfügen"
                    v-model="myConfig.includeAdLoopEnd"
                    name="config[includeAdLoopEnd]"
                />
                <form-selectize
                    label="Veranstaltungswerbung bei folgenden Elementen einfügen"
                    multiple
                    :options="myItems"
                    v-model="myConfig.includeAdLoopElements"
                    name="config[includeAdLoopElements][]"
                />
                <hr />
                <form-selectize
                    label="Veranstaltungen aus folgenden Kirchengemeinden einschließen"
                    :key="myCities.length"
                    multiple
                    v-model="myConfig.showAdsFromCities"
                    name="config[showAdsFromCities][]"
                    :options="myCities"
                />
                <hr />
                <form-input
                    label="Werbefolien nach ___ Sekunden weiterschalten"
                    v-model="myConfig.adLoopDelay"
                    name="config[adLoopDelay]"
                    type="number"
                    min="0"
                    help="Bei 0 erfolgt keine automatische Weiterschaltung"
                />
            </tab>
            <tab id="format">
                <form-selectize
                    label="Dateiformat"
                    v-model="myConfig.outputFormat"
                    :options="[
                        { id: 'ppt', name: 'Microsoft PowerPoint (.pptx, .pptm)' },
                        { id: 'odp', name: 'OpenDocument Presentation (.odp)' },
                    ]"
                />
            </tab>
        </tabs>
    </liturgy-sheet-configuration-layout>
</template>

<script>
import LiturgySheetConfigurationLayout from './LiturgySheetConfigurationLayout.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormFileUploader from '../../../components/Ui/forms/FormFileUploader.vue'
import AttachmentList from '../../../components/Ui/elements/AttachmentList.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import { typedApi } from '../../../components/LiturgyEditor/Types/ApiClient.js'

/**
 * @typedef {import('../../../components/Ui/elements/attachmentTypes').AttachmentRecord & { id: number, cut?: string }} PptAttachment
 */

/**
 * @typedef {Object} PptService
 * @property {number} id Nummer des Gottesdienstes.
 * @property {string} slug URL-Slug des Gottesdienstes.
 * @property {number} [city_id] Kirchengemeinde des Gottesdienstes.
 * @property {PptAttachment[]} [attachments] Anhänge des Gottesdienstes.
 * @property {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgyBlock[]} [liturgy_blocks] Ablauf des Gottesdienstes.
 * @property {unknown} [liturgy] Alternativer Ablauf des Gottesdienstes.
 */

/**
 * @typedef {Object} PptConfig
 * @property {string} [backgroundColor] Hintergrundfarbe für Textfolien.
 * @property {string} [backgroundColorEmpty] Hintergrundfarbe für leere Folien.
 * @property {string} [textColor] Textfarbe.
 * @property {string} [verticalAlignment] Vertikale Ausrichtung.
 * @property {number} [fontSize] Schriftgröße.
 * @property {string} [slideBetweenElements] Zwischenfolie.
 * @property {string} [titleSlideTitle] Titel der Titelfolie.
 * @property {string} [titleSlideSubtitle] Untertitel der Titelfolie.
 * @property {number | null} [titleSlideAttachmentId] Anhang der Titelfolie.
 * @property {boolean} [includeJingleAndIntro] Jingle und Intro einbinden.
 * @property {boolean} [includeCredits] Mitwirkende anzeigen.
 * @property {boolean} [includeSongList] Liederliste anzeigen.
 * @property {boolean} [includeSongbookReference] Liederbuchhinweise anzeigen.
 * @property {boolean} [renderMusic] Noten statt Text verwenden.
 * @property {boolean} [includeVirtualSongsheetQR] QR-Code anzeigen.
 * @property {boolean} [includeAdLoopStart] Werbung am Anfang einfügen.
 * @property {boolean} [includeAdLoopEnd] Werbung am Ende einfügen.
 * @property {Array<number | string>} [includeAdLoopElements] Elemente mit Werbung.
 * @property {Array<number | string>} [showAdsFromCities] Kirchengemeinden mit Werbung.
 * @property {number} [adLoopDelay] Weiterschaltung in Sekunden.
 * @property {string} [outputFormat] Ausgabeformat.
 */

export default {
    name: 'SongPPTSongSheetConfiguration',
    components: {
        TabHeaders,
        TabHeader,
        FormSelectize,
        FormFileUploader,
        AttachmentList,
        FormInput,
        Tabs,
        Tab,
        FormCheck,
        LiturgySheetConfigurationLayout,
    },
    props: {
        service: {
            /** @type {import('vue').PropType<PptService>} */
            type: Object,
            required: true,
        },
        sheetConfig: {
            /** @type {import('vue').PropType<import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet>} */
            type: Object,
            required: true,
        },
        config: {
            /** @type {import('vue').PropType<PptConfig | null>} */
            type: Object,
            default: null,
        },
    },
    /**
     * Lädt die Kirchengemeinden für die Werbeeinstellungen.
     *
     * @returns {void}
     */
    created() {
        typedApi(this.$api)()
            .get(route('api.cities.index'))
            .then((response) => {
                this.myCities = response.data
            })
    },
    data() {
        const myConfig = /** @type {PptConfig} */ (/** @type {unknown} */ (this.config || {}))
        if (!(myConfig.showAdsFromCities || []).length && this.service.city_id !== undefined)
            myConfig.showAdsFromCities = [this.service.city_id]
        if (!myConfig.outputFormat) myConfig.outputFormat = 'ppt'
        if (!myConfig.slideBetweenElements) myConfig.slideBetweenElements = 'empty'

        const myItems = /** @type {Array<{ id: number, name?: string }>} */ ([])
        if (!(myConfig.includeAdLoopElements || []).length) myConfig.includeAdLoopElements = []
        const blocks =
            /** @type {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgyBlock[]} */ (
                /** @type {unknown} */ (this.service.liturgy || this.service.liturgy_blocks || [])
            )
        blocks.forEach((block) => {
            block.items.forEach((item) => {
                myItems.push({ id: item.id, name: item.title })
            })
        })

        return {
            myCities: /** @type {Array<{ id: number, name?: string }>} */ ([]),
            myConfig,
            myItems,
            myColorOptions: [
                { id: 'FF043b04', name: 'Grün (für Greenscreen bei der Liveübertragung)' },
                { id: 'FF000000', name: 'Schwarz' },
                { id: 'FFFFFFFF', name: 'Weiß' },
            ],
            myAlignmentOptions: [
                { id: 't', name: 'Am oberen Rand ausrichten' },
                { id: 'b', name: 'Am unteren Rand ausrichten' },
                { id: 'ctr', name: 'Mittig ausrichten' },
                { id: 'auto', name: 'Automatisch ausrichten' },
            ],
        }
    },
    computed: {
        titleSlideAttachments() {
            return (this.service.attachments || []).filter(
                (attachment) => attachment.cut === 'ppt-title-slide',
            )
        },
        titleSlidePreset() {
            return {
                title: 'Titelfolie (16:9)',
                cut: 'ppt-title-slide',
                width: 1920,
                height: 1080,
            }
        },
    },
    methods: {
        /**
         * Store the uploaded title-slide attachment in the export configuration.
         *
         * @param {PptAttachment[]} attachments Aktuell zum Gottesdienst gehörende Anhänge.
         * @returns {void}
         */
        setTitleSlideAttachment(attachments) {
            const available = attachments || []
            const attachment = available.find((item) => item.cut === 'ppt-title-slide')
            if (!attachment) {
                this.myConfig.titleSlideAttachmentId = null
                this.service.attachments = attachments?.length
                    ? attachments
                    : (this.service.attachments || []).filter(
                          (item) => item.cut !== 'ppt-title-slide',
                      )
                return
            }
            this.myConfig.titleSlideAttachmentId = attachment.id
            this.service.attachments = [
                ...(this.service.attachments || []).filter(
                    (item) => item.cut !== 'ppt-title-slide',
                ),
                attachment,
            ]
        },
    },
}
</script>

<style scoped></style>
