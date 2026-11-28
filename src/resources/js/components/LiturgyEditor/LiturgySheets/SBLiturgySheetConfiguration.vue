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
    <liturgy-sheet-configuration-form
        :service="service"
        :sheet="sheet"
    >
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
        <form-check
            label="Liederliste am Anfang"
            v-model="myConfig.includeSongList"
            name="config[includeSongList]"
        />
    </liturgy-sheet-configuration-form>
</template>

<script>
import LiturgySheetConfigurationForm from './LiturgySheetConfigurationForm.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import Tabs from '../../Ui/tabs/tabs.vue'
import Tab from '../../Ui/tabs/tab.vue'
import TabHeaders from '../../Ui/tabs/tabHeaders.vue'
import TabHeader from '../../Ui/tabs/tabHeader.vue'
export default {
    name: 'SBLiturgySheetConfiguration',
    components: {
        TabHeader,
        TabHeaders,
        Tab,
        Tabs,
        FormInput,
        FormSelectize,
        FormCheck,
        LiturgySheetConfigurationForm,
    },
    props: ['service', 'sheet'],
    data() {
        return {
            myConfig: this.sheet.config,
        }
    },
}
</script>

<style scoped></style>
