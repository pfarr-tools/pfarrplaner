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
        :title="sheetConfig.title"
        :service="service"
        :sheet-config="sheetConfig"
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
                v-if="service.city.konfiapp_apikey && service.konfiapp_event_qr"
                v-model="myConfig.includeFullReadings"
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

export default {
    name: 'FullTextLiturgySheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationLayout },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
        sheetConfig: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
        config: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        return {
            myConfig: this.config,
        }
    },
}
</script>

<style scoped></style>
