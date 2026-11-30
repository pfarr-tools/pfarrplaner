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
        :title="sheetTitle"
        :service="layoutService"
        :sheet-config="layoutSheetConfig"
    >
        <fieldset>
            <legend>Lieder</legend>
            <FormCheck
                v-model="myConfig.renderMusic"
                label="Wo möglich, Noten abdrucken"
                name="config[renderMusic]"
            />
            <FormCheck
                v-model="myConfig.renderMusic"
                label="Verse beim Notendruck kombinieren"
                name="config[mergeVerses]"
            />
        </fieldset>
    </LiturgySheetConfigurationLayout>
</template>

<script>
import LiturgySheetConfigurationLayout from './LiturgySheetConfigurationLayout.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'

/** @typedef {{ slug: string, [key: string]: unknown }} ConfigService */

export default {
    name: 'SongSheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationLayout },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        sheetConfig: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        config: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        return {
            myConfig: /** @type {{ renderMusic: boolean }} */ (
                /** @type {unknown} */ (this.config)
            ),
        }
    },
    computed: {
        /**
         * Liefert den Titel des ausgewählten Liturgieblatts.
         *
         * @returns {string} Blatt-Titel.
         */
        sheetTitle() {
            return typeof this.sheetConfig['title'] === 'string' ? this.sheetConfig['title'] : ''
        },
        /**
         * Liefert den Gottesdienst mit der für das Layout erforderlichen Kennung.
         *
         * @returns {ConfigService} Gottesdienst des Liturgieblatts.
         */
        layoutService() {
            return /** @type {ConfigService} */ (/** @type {unknown} */ (this.service))
        },
        /**
         * Liefert das Liturgieblatt mit der für das Layout erforderlichen Kennung.
         *
         * @returns {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet} Liturgieblatt.
         */
        layoutSheetConfig() {
            return /** @type {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet} */ (
                /** @type {unknown} */ (this.sheetConfig)
            )
        },
    },
}
</script>

<style scoped></style>
