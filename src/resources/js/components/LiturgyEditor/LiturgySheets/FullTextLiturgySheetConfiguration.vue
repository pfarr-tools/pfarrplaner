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
    <LiturgySheetConfigurationForm
        :service="service"
        :sheet="sheet"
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
                v-if="sheetService.city?.hasKonfiAppKey"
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
    </LiturgySheetConfigurationForm>
</template>

<script>
import LiturgySheetConfigurationForm from './LiturgySheetConfigurationForm.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * Gottesdienst im Sheet-Konfigurator.
 *
 * @typedef {Object} LiturgySheetService
 * @property {{hasKonfiAppKey?: boolean}} city Gemeinde des Gottesdienstes.
 */

export default {
    name: 'FullTextLiturgySheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationForm },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        sheet: {
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            myConfig: this.sheet['config'],
            sheetService: /** @type {LiturgySheetService} */ (
                /** @type {unknown} */ (this.service)
            ),
        }
    },
}
</script>

<style scoped></style>
