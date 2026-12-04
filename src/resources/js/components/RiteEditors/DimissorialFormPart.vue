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
                    :model-value="myParent.dimissorial_issuer ?? null"
                    name="dimissorial_issuer"
                    label="Zuständiges Pfarramt"
                    @update:model-value="myParent.dimissorial_issuer = $event"
                />
            </div>
            <div
                v-if="needed"
                class="col-md-3"
            >
                <FormDatePicker
                    :model-value="myParent.dimissorial_requested ?? null"
                    name="dimissorial_requested"
                    label="Beantragt"
                    :is-checked-item="true"
                    @update:model-value="myParent.dimissorial_requested = $event"
                />
            </div>
            <div
                v-if="needed"
                class="col-md-3"
            >
                <FormDatePicker
                    :model-value="myParent.dimissorial_received ?? null"
                    name="dimissorial_received"
                    label="Erhalten"
                    :is-checked-item="true"
                    @update:model-value="myParent.dimissorial_received = $event"
                />
            </div>
        </div>
        <DimissorialUrl
            v-if="needed"
            :url="myParent.dimissorialUrl ?? null"
        />
    </fieldset>
</template>

<script>
import FormCheck from '../Ui/forms/FormCheck.vue'
import FormInput from '../Ui/forms/FormInput.vue'
import FormDatePicker from '../Ui/forms/FormDatePicker.vue'
import DimissorialUrl from './DimissorialUrl.vue'

/**
 * Elterndatensatz mit den Angaben zum Dimissoriale.
 *
 * @typedef {Object} DimissorialParent
 * @property {string} [dimissorial_issuer] Zuständiges Pfarramt.
 * @property {string|null|undefined} [dimissorial_requested] Beantragt-Datum.
 * @property {string|null|undefined} [dimissorial_received] Erhalten-Datum.
 * @property {string|null} [dimissorialUrl] Link zum Dimissoriale.
 * @property {boolean|undefined} [needs_dimissorial] Ob ein Dimissoriale benötigt wird.
 */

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
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const myParent = /** @type {DimissorialParent} */ (/** @type {unknown} */ (this.parent))
        myParent.dimissorial_requested = /** @type {string|null|undefined} */ (
            normalizeDateValue(myParent.dimissorial_requested)
        )
        myParent.dimissorial_received = /** @type {string|null|undefined} */ (
            normalizeDateValue(myParent.dimissorial_received)
        )

        return {
            myParent: myParent,
            needed: myParent.needs_dimissorial,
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
