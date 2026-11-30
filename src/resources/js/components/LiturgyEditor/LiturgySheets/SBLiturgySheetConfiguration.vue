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
        <FormCheck
            v-model="myConfig.includeSongList"
            label="Liederliste am Anfang"
            name="config[includeSongList]"
        />
    </LiturgySheetConfigurationForm>
</template>

<script>
import LiturgySheetConfigurationForm from './LiturgySheetConfigurationForm.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * Konfigurationsfelder des Liturgieblatts für den Spendenbericht.
 *
 * @typedef {Object} SbSheetConfig
 * @property {boolean} [includeJingleAndIntro] Platzhalter für Jingle und Intro anzeigen.
 * @property {boolean} [includeCredits] Mitwirkende anzeigen.
 * @property {boolean} [includeSongList] Liederliste am Anfang anzeigen.
 */

export default {
    name: 'SBLiturgySheetConfiguration',
    components: {
        FormCheck,
        LiturgySheetConfigurationForm,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        sheet: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            myConfig: /** @type {SbSheetConfig} */ (/** @type {unknown} */ (this.sheet['config'])),
        }
    },
}
</script>

<style scoped></style>
