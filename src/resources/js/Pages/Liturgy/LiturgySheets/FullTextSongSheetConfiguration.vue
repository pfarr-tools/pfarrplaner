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
        :title="typedTitle"
        :service="typedService"
        :sheet-config="typedSheetConfig"
    >
        <fieldset>
            <legend>Folgende Inhalte mit einschließen:</legend>
            <FormCheck
                v-model="myConfig.includeSongTexts"
                label="Komplette Liedtexte"
                name="config[includeSongTexts]"
            />
            <FormCheck
                v-model="myConfig.includeFullReadings"
                label="Komplette Schriftlesungen"
                name="config[includeFullReadings]"
            />
            <FormCheck
                v-model="myConfig.includeRecipients"
                label="Ausführende Personen"
                name="config[includeRecipients]"
            />
            <FormCheck
                v-if="typedService.city?.hasKonfiAppKey && typedService.konfiapp_event_qr"
                v-model="myConfig.includeQR"
                label="QR-Code für KonfiApp"
                name="config[includeQR]"
            />
        </fieldset>
        <fieldset>
            <legend>Layout</legend>
            <FormCheck
                v-model="myConfig.pageNumbers"
                label="Seitenzahlen"
                name="config[pageNumbers]"
            />
        </fieldset>
    </LiturgySheetConfigurationLayout>
</template>

<script>
import LiturgySheetConfigurationLayout from './LiturgySheetConfigurationLayout.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * Gottesdienst mit der für den Download benötigten Kennung.
 *
 * @typedef {{
 *   slug: string,
 *   city?: { hasKonfiAppKey?: boolean },
 *   konfiapp_event_qr?: unknown,
 *   [key: string]: unknown,
 * }} LiturgyConfigService
 */

/**
 * Liturgieblatt mit dem Schlüssel für den Download.
 *
 * @typedef {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet} LiturgySheet
 */

/**
 * Einstellungen der Volltext-Liedblatt-Ausgabe.
 *
 * @typedef {{
 *   includeSongTexts?: boolean,
 *   includeFullReadings?: boolean,
 *   includeRecipients?: boolean,
 *   includeQR?: boolean,
 *   pageNumbers?: boolean,
 *   [key: string]: unknown,
 * }} FullTextSheetConfig
 */

export default {
    name: 'FullTextLiturgySheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationLayout },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        sheetConfig: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        config: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        return {
            myConfig: /** @type {FullTextSheetConfig} */ (/** @type {unknown} */ (this.config)),
        }
    },
    computed: {
        /**
         * Gibt den Gottesdienst in der vom Layout erwarteten Struktur zurück.
         *
         * @returns {LiturgyConfigService} Gottesdienst mit Download-Kennung.
         */
        typedService() {
            return /** @type {LiturgyConfigService} */ (/** @type {unknown} */ (this.service))
        },
        /**
         * Gibt das Liturgieblatt in der vom Layout erwarteten Struktur zurück.
         *
         * @returns {LiturgySheet} Liturgieblatt mit Download-Schlüssel.
         */
        typedSheetConfig() {
            return /** @type {LiturgySheet} */ (/** @type {unknown} */ (this.sheetConfig))
        },
        /**
         * Gibt den Titel des Liturgieblatts für das Layout zurück.
         *
         * @returns {string | null} Titel des Ausgabeformats.
         */
        typedTitle() {
            return /** @type {string | null} */ (/** @type {unknown} */ (this.sheetConfig['title']))
        },
    },
}
</script>

<style scoped></style>
