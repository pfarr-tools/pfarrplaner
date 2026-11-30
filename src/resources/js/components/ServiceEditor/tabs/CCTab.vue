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
    <div class="cc-tab">
        <div class="form-group">
            <FormCheck
                v-model="myService.cc"
                name="cc"
                label="Parallel findet ein Kindergottesdienst statt."
            />
        </div>
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    v-model="myService.cc_alt_time"
                    name="cc_alt_time"
                    label="Vom Gottesdienst abweichende Uhrzeit"
                    :help="
                        'Leer lassen, wenn der Kindergottesdienst zur selben Zeit (' +
                        myService.timeText +
                        ') beginnt.'
                    "
                    placeholder="HH:MM"
                    :disabled="disabled"
                />
            </div>
            <div class="col-md-6">
                <FormInput
                    v-model="myService.cc_location"
                    name="cc_location"
                    label="Ort der Kinderkirche"
                    :help="ccDefaultLocation ? 'Leer lassen für: ' + ccDefaultLocation : ''"
                    :disabled="disabled"
                />
            </div>
        </div>
        <hr />
        <div class="form-group">
            <FormTextarea
                v-model="myService.cc_lesson"
                name="cc_lesson"
                label="Thema des Kindergottesdiensts"
                :disabled="disabled"
            />
        </div>
        <hr />
        <div class="form-group">
            <FormInput
                v-model="myService.cc_staff"
                name="cc_staff"
                label="Mitarbeitende"
                :disabled="disabled"
            />
        </div>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * @typedef {Object} CCService
 * @property {boolean | number} cc Gibt an, ob ein Kindergottesdienst stattfindet.
 * @property {string | null} cc_alt_time Abweichende Uhrzeit.
 * @property {string} timeText Angezeigte Uhrzeit des Gottesdienstes.
 * @property {string | null} cc_location Ort der Kinderkirche.
 * @property {string | null} cc_lesson Thema des Kindergottesdienstes.
 * @property {string | null} cc_staff Mitarbeitende des Kindergottesdienstes.
 *
 * @typedef {{ cc_default_location?: string | null } | null | undefined} CCLocation
 */

export default {
    name: 'CCTab',
    components: {
        FormCheck,
        FormTextarea,
        FormInput,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const myService = /** @type {CCService} */ ({ ...this.service })
        const altTime = myService.cc_alt_time
        myService.cc_alt_time = altTime ? altTime.substr(0, 5) : null

        return {
            myService: myService,
        }
    },
    computed: {
        disabled() {
            return this.myService.cc === false || this.myService.cc === 0
        },
        /**
         * Liefert den hinterlegten Standardort der Kinderkirche.
         *
         * @returns {string} Standardort oder ein leerer String.
         */
        ccDefaultLocation() {
            const location = /** @type {CCLocation} */ (this.service['location'])
            return location?.cc_default_location ?? ''
        },
    },
    methods: {},
}
</script>

<style scoped></style>
