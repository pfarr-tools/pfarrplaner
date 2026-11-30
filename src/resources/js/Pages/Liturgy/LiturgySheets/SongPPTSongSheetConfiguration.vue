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
    <LiturgySheetConfigurationLayout
        :title="sheetConfig.title || ''"
        :service="service"
        :sheet-config="sheetConfig"
    >
        <TabHeaders>
            <TabHeader
                id="colorscheme"
                :active="true"
                title="Farbschema"
            />
            <TabHeader
                id="layout"
                title="Layout"
            />
            <TabHeader
                id="content"
                title="Inhalte"
            />
            <TabHeader
                id="ads"
                title="Werbung"
            />
            <TabHeader
                id="format"
                title="Ausgabeformat"
            />
        </TabHeaders>
        <Tabs>
            <Tab
                id="colorscheme"
                :active="true"
            >
                <input
                    v-model="myConfig.backgroundColor"
                    type="hidden"
                    name="config[backgroundColor]"
                />
                <FormSelectize
                    v-model="myConfig.backgroundColor"
                    label="Hintergrundfarbe für Folien mit Text"
                    :options="myColorOptions"
                />
                <input
                    v-model="myConfig.backgroundColorEmpty"
                    type="hidden"
                    name="config[backgroundColorEmpty]"
                />
                <FormSelectize
                    v-model="myConfig.backgroundColorEmpty"
                    label="Hintergrundfarbe für Folien ohne Text"
                    :options="myColorOptions"
                />
                <input
                    v-model="myConfig.textColor"
                    type="hidden"
                    name="config[textColor]"
                />
                <FormSelectize
                    v-model="myConfig.textColor"
                    label="Textfarbe"
                    :options="myColorOptions"
                />
                <input
                    v-model="myConfig.verticalAlignment"
                    type="hidden"
                    name="config[verticalAlignment]"
                />
            </Tab>
            <Tab id="layout">
                <FormSelectize
                    v-model="myConfig.verticalAlignment"
                    label="Vertikale Ausrichtung der Texte"
                    :options="myAlignmentOptions"
                />
                <FormInput
                    :model-value="myConfig.fontSize ?? null"
                    label="Schrifgröße"
                    type="number"
                    @update:model-value="myConfig.fontSize = $event"
                />
            </Tab>
            <Tab id="content">
                <FormSelectize
                    v-model="myConfig.slideBetweenElements"
                    label="Folie zwischen den Elementen einfügen"
                    name="config[slideBetweenElements]"
                    :options="[
                        { id: 'none', name: 'Keine' },
                        { id: 'empty', name: 'Leere Folie' },
                        { id: 'title', name: 'Titelfolie' },
                    ]"
                />
                <template v-if="myConfig.slideBetweenElements === 'title'">
                    <FormInput
                        :model-value="myConfig.titleSlideTitle ?? null"
                        label="Titel der Titelfolie"
                        name="config[titleSlideTitle]"
                        @update:model-value="myConfig.titleSlideTitle = $event"
                    />
                    <FormInput
                        :model-value="myConfig.titleSlideSubtitle ?? null"
                        label="Untertitel der Titelfolie"
                        name="config[titleSlideSubtitle]"
                        @update:model-value="myConfig.titleSlideSubtitle = $event"
                    />
                    <input
                        v-model="myConfig.titleSlideAttachmentId"
                        type="hidden"
                        name="config[titleSlideAttachmentId]"
                    />
                    <FormFileUploader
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
                    <AttachmentList
                        :model-value="titleSlideAttachments"
                        :prevent-empty-list-message="true"
                        delete-route-name="service.detach"
                        parent-type="service"
                        parent-route-key="slug"
                        :parent-object="service"
                        @update:model-value="setTitleSlideAttachment"
                    />
                </template>
                <FormCheck
                    v-model="myConfig.includeJingleAndIntro"
                    label="Platzhalter für Jingle, Intro, ..."
                    name="config[includeJingleAndIntro]"
                />
                <FormCheck
                    v-model="myConfig.includeCredits"
                    label="Mitwirkende anzeigen"
                    name="config[includeCredits]"
                />
                <hr />
                <FormCheck
                    v-model="myConfig.includeSongList"
                    label="Liederliste am Anfang"
                    name="config[includeSongList]"
                />
                <FormCheck
                    v-model="myConfig.includeSongbookReference"
                    label="Hinweis auf Liederbuch vor jedem Lied"
                    name="config[includeSongbookReference]"
                />
                <FormCheck
                    v-model="myConfig.renderMusic"
                    label="Wo möglich, Noten statt Text verwenden"
                    name="config[renderMusic]"
                />
                <FormCheck
                    v-model="myConfig.includeVirtualSongsheetQR"
                    label="QR-Code für digitales Liedblatt anzeigen"
                    name="config[includeVirtualSongsheetQR]"
                />
            </Tab>
            <Tab id="ads">
                <FormCheck
                    v-model="myConfig.includeAdLoopStart"
                    label="Veranstaltungswerbung am Anfang einfügen"
                    name="config[includeAdLoopStart]"
                />
                <FormCheck
                    v-model="myConfig.includeAdLoopEnd"
                    label="Veranstaltungswerbung am Ende einfügen"
                    name="config[includeAdLoopEnd]"
                />
                <FormSelectize
                    v-model="myConfig.includeAdLoopElements"
                    label="Veranstaltungswerbung bei folgenden Elementen einfügen"
                    multiple
                    :options="myItems"
                    name="config[includeAdLoopElements][]"
                />
                <hr />
                <FormSelectize
                    :key="myCities.length"
                    v-model="myConfig.showAdsFromCities"
                    label="Veranstaltungen aus folgenden Kirchengemeinden einschließen"
                    multiple
                    name="config[showAdsFromCities][]"
                    :options="myCities"
                />
                <hr />
                <FormInput
                    :model-value="myConfig.adLoopDelay ?? null"
                    label="Werbefolien nach ___ Sekunden weiterschalten"
                    name="config[adLoopDelay]"
                    type="number"
                    min="0"
                    help="Bei 0 erfolgt keine automatische Weiterschaltung"
                    @update:model-value="myConfig.adLoopDelay = $event"
                />
            </Tab>
            <Tab id="format">
                <FormSelectize
                    v-model="myConfig.outputFormat"
                    label="Dateiformat"
                    :options="[
                        { id: 'ppt', name: 'Microsoft PowerPoint (.pptx, .pptm)' },
                        { id: 'odp', name: 'OpenDocument Presentation (.odp)' },
                    ]"
                />
            </Tab>
        </Tabs>
    </LiturgySheetConfigurationLayout>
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
                myItems.push(
                    item.title === undefined ? { id: item.id } : { id: item.id, name: item.title },
                )
            })
        })

        return {
            myCities: /** @type {Array<{ id: number, name?: string }>} */ ([]),
            myAttachments: [...(this.service.attachments || [])],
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
            return this.myAttachments.filter((attachment) => attachment.cut === 'ppt-title-slide')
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
                this.myAttachments = attachments?.length
                    ? attachments
                    : this.myAttachments.filter((item) => item.cut !== 'ppt-title-slide')
                return
            }
            this.myConfig.titleSlideAttachmentId = attachment.id
            this.myAttachments = [
                ...this.myAttachments.filter((item) => item.cut !== 'ppt-title-slide'),
                attachment,
            ]
        },
    },
}
</script>

<style scoped></style>
