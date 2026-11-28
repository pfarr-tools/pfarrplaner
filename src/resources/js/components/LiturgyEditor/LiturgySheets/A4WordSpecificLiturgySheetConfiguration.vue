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
        <p>
            Zusätzlich zur Tabelle mit dem Ablauf können die Texte für bestimmte Benutzer mit
            ausgegeben werden.
        </p>
        <fieldset>
            <div v-if="recipients.length == 0">
                Bitte warten, die Liste wird geladen...
                <span class="mdi mdi-spin mdi-loading"></span>
            </div>
            <input
                v-for="recipient in myConfig.recipients"
                :key="recipient"
                type="hidden"
                name="config[recipients][]"
                :value="recipient"
            />
            <FormSelectize
                v-if="recipients.length > 0"
                multiple
                name="config[recipients][]"
                label="Texte für folgende Benutzer ausgeben"
                v-model="myConfig.recipients"
                :options="recipients"
            />
        </fieldset>
        <fieldset v-if="myConfig.recipients.length > 0">
            <legend>Folgende Inhalte mit einschließen:</legend>
            <FormCheck
                label="Übersichtstabelle"
                v-model="myConfig.includeTable"
                name="config[includeTable]"
            />
            <FormCheck
                label="Individuelle Texte für die genannten Personen"
                v-model="myConfig.includeTexts"
                name="config[includeTexts]"
            />
            <div v-if="myConfig.includeTexts">
                <FormCheck
                    label="Lieder, Psalmen usw. immer mit einschließen"
                    v-model="myConfig.includeSongTexts"
                    name="config[includeSongTexts]"
                />
                <FormCheck
                    v-if="!myConfig.includeAllTexts"
                    label="Zwischenüberschriften für alle Elemente im Ablauf"
                    v-model="myConfig.includeAdditionalHeaders"
                    name="config[includeAdditionalHeaders]"
                />
                <FormCheck
                    label="Texte der anderen Mitwirkenden"
                    v-model="myConfig.includeAllTexts"
                    name="config[includeAllTexts]"
                />
                <FormCheck
                    label="Bei Schriftlesungen Bibeltext mit einschließen"
                    v-model="myConfig.includeFullReadings"
                    name="config[includeFullReadings]"
                />
            </div>
        </fieldset>
    </LiturgySheetConfigurationForm>
</template>

<script>
import LiturgySheetConfigurationForm from './LiturgySheetConfigurationForm.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
const axios = window.axios
export default {
    name: 'A4WordSpecificLiturgySheetConfiguration',
    components: { FormSelectize, FormCheck, LiturgySheetConfigurationForm },
    props: {
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        sheet: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').LiturgySheet>} */
            type: Object,
            required: true,
        },
    },
    /**
     * Lädt die möglichen Empfänger der Predigthilfen.
     *
     * @returns {Promise<void>}
     */
    async created() {
        this.recipients = (
            await axios.get(route('liturgy.recipients', [this.service.slug]))
        ).data.recipients
    },
    data() {
        return {
            myConfig:
                /** @type {{ recipients: number[], includeTable?: boolean, includeTexts?: boolean, includeSongTexts?: boolean, includeAllTexts?: boolean, includeAdditionalHeaders?: boolean, includeFullReadings?: boolean }} */ (
                    /** @type {unknown} */ (this.sheet.config || { recipients: [] })
                ),
            recipients: /** @type {Array<{ id: number, name?: string }>} */ ([]),
        }
    },
}
</script>

<style scoped></style>
