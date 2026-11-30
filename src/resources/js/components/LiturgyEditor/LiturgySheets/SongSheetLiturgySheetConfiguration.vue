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
    </LiturgySheetConfigurationForm>
</template>

<script>
import LiturgySheetConfigurationForm from './LiturgySheetConfigurationForm.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * Konfiguration des Liederblatts.
 *
 * @typedef {Object} SongSheetConfig
 * @property {boolean|number} [renderMusic] Noten abdrucken, wo möglich.
 * @property {boolean|number} [mergeVerses] Verse beim Notendruck kombinieren.
 */

export default {
    name: 'SongSheetLiturgySheetConfiguration',
    components: { FormCheck, LiturgySheetConfigurationForm },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
        sheet: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        const sheet = /** @type {{ config: SongSheetConfig }} */ (
            /** @type {unknown} */ (this.sheet)
        )
        return {
            myConfig: sheet.config,
        }
    },
}
</script>

<style scoped></style>
