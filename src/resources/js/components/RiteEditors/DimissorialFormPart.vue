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
    <fieldset class="dimissorial-form-part">
        <legend>Dimissoriale</legend>
        <div class="row">
            <div class="col-md-3">
                <FormCheck
                    v-model="needed"
                    name="needs_dimissorial"
                    label="Dimissoriale benötigt"
                />
            </div>
            <div
                v-if="needed"
                class="col-md-3"
            >
                <FormInput
                    v-model="myParent.dimissorial_issuer"
                    name="dimissorial_issuer"
                    label="Zuständiges Pfarramt"
                />
            </div>
            <div
                v-if="needed"
                class="col-md-3"
            >
                <FormDatePicker
                    v-model="myParent.dimissorial_requested"
                    name="dimissorial_requested"
                    label="Beantragt"
                    :is-checked-item="true"
                />
            </div>
            <div
                v-if="needed"
                class="col-md-3"
            >
                <FormDatePicker
                    v-model="myParent.dimissorial_received"
                    name="dimissorial_received"
                    label="Erhalten"
                    :is-checked-item="true"
                />
            </div>
        </div>
        <DimissorialUrl
            v-if="needed"
            :url="myParent.dimissorialUrl"
        />
    </fieldset>
</template>

<script>
import FormCheck from '../Ui/forms/FormCheck.vue'
import FormInput from '../Ui/forms/FormInput.vue'
import FormDatePicker from '../Ui/forms/FormDatePicker.vue'
import DimissorialUrl from './DimissorialUrl.vue'

/**
 * Normalisiert ein Datum aus dem Formular auf DD.MM.YYYY.
 *
 * @param {unknown} value Rohe Datumseingabe.
 * @returns {unknown} Normalisiertes Datum oder der Ursprungswert.
 */
function normalizeDateValue(value) {
    if (!value) return value
    if (typeof value === 'string' && moment(value, 'DD.MM.YYYY', true).isValid()) return value

    if (typeof value !== 'string' && !(value instanceof Date)) return ''
    const parsedValue = moment(value, 'YYYY-MM-DD', true)
    if (parsedValue.isValid()) return parsedValue.format('DD.MM.YYYY')

    return ''
}

export default {
    name: 'DimissorialFormPart',
    components: { DimissorialUrl, FormDatePicker, FormInput, FormCheck },
    props: {
        parent: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const myParent = this.parent
        myParent.dimissorial_requested = normalizeDateValue(myParent.dimissorial_requested)
        myParent.dimissorial_received = normalizeDateValue(myParent.dimissorial_received)

        return {
            myParent: myParent,
            needed: this.parent.needs_dimissorial,
        }
    },
    watch: {
        needed: function (newV, _oldV) {
            this.myParent.needs_dimissorial = newV
        },
    },
}
</script>

<style scoped></style>
