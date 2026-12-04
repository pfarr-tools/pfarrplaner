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
        :title="mySheetConfig.title ?? null"
        :service="configService"
        :sheet-config="mySheetConfig"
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
        </fieldset>
    </LiturgySheetConfigurationLayout>
</template>

<script>
import LiturgySheetConfigurationLayout from './LiturgySheetConfigurationLayout.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'

/** @typedef {{ slug: string, [key: string]: unknown }} LiturgyConfigService */
/** @typedef {import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet} LiturgySheetConfig */
/** @typedef {{ includeSongTexts?: boolean, includeFullReadings?: boolean, [key: string]: unknown }} SheetConfigValues */

export default {
    name: 'A4WordSpecificLiturgySheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationLayout },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        sheetConfig: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        config: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const recipients = /** @type {Array<{ id: number, name?: string }>} */ ([])
        const config = /** @type {SheetConfigValues} */ (/** @type {unknown} */ (this.config))
        const service = /** @type {LiturgyConfigService} */ (/** @type {unknown} */ (this.service))
        const sheetConfig = /** @type {LiturgySheetConfig} */ (
            /** @type {unknown} */ (this.sheetConfig)
        )

        return {
            myConfig: config,
            recipients: recipients,
            configService: service,
            mySheetConfig: sheetConfig,
        }
    },
}
</script>

<style scoped></style>
