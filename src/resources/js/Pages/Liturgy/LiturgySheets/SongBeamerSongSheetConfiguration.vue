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
    </LiturgySheetConfigurationLayout>
</template>

<script>
import LiturgySheetConfigurationLayout from './LiturgySheetConfigurationLayout.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'

export default {
    name: 'SongBeamerSongSheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationLayout },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
        sheetConfig: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
        config: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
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
