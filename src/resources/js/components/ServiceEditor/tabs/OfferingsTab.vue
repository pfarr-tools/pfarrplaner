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
    <div class="home-tab">
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    v-model="myService.offerings_counter1"
                    name="offerings_counter1"
                    label="Opferzähler*in 1"
                />
            </div>
            <div class="col-md-6">
                <FormInput
                    v-model="myService.offerings_counter2"
                    name="offerings_counter2"
                    label="Opferzähler*in 2"
                />
            </div>
        </div>
        <hr />
        <div
            v-if="hasAnnouncements"
            class="alert alert-warning"
        >
            <b>Bitte beachte:</b> Diesem Gottesdienst wurde eine Datei namens "Bekanntgaben"
            angehängt. Diese überschreibt die automatisch erstellten Bekanntmachungen. Änderungen an
            den folgenden Feldern werden daher möglicherweise nicht bei den Bekanntgaben
            berücksichtigt.
        </div>
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    v-model="myService.offering_goal"
                    name="offering_goal"
                    label="Opferzweck"
                />
                <FormInput
                    v-model="myService.offering_description"
                    name="offering_description"
                    label="Anmerkungen zum Opfer"
                    help="Anmerkungen für den Opferplan"
                />
                <FormRadioGroup
                    v-model="myService.offering_type"
                    name="offering_type"
                    label="Opfertyp"
                    :items="{
                        '': 'eigener Beschluss',
                        eO: 'empfohlenes Opfer',
                        PO: 'Pflichtopfer',
                    }"
                />
            </div>
            <div class="col-md-6">
                <FormTextarea
                    v-model="myService.offering_text"
                    name="offering_text"
                    label="Text zum Opfer"
                    placeholder="z.B. Brief des Landesbischofs"
                />
            </div>
        </div>
        <hr />
        <FormInput
            v-model="myService.offering_amount"
            name="offering_amount"
            label="Eingegangene Summe"
        />
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormRadioGroup from '../../Ui/forms/FormRadioGroup.vue'

/**
 * Opferbezogene Felder des Gottesdienstes, die dieser Tab bearbeitet.
 *
 * @typedef {{
 *   offerings_counter1: string,
 *   offerings_counter2: string,
 *   offering_goal: string,
 *   offering_description: string,
 *   offering_type: string,
 *   offering_text: string,
 *   offering_amount: string | number,
 *   attachments: import('../types').ServiceAttachment[]
 * }} OfferingService
 */

export default {
    name: 'OfferingsTab',
    components: {
        FormRadioGroup,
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
        /** @type {OfferingService} */
        const myService = /** @type {OfferingService} */ (/** @type {unknown} */ (this.service))
        return {
            myService,
        }
    },
    computed: {
        hasAnnouncements() {
            let found = false
            const attachments = /** @type {import('../types').ServiceAttachment[]} */ (
                /** @type {unknown} */ (this.service['attachments'] ?? [])
            )
            attachments.forEach((attachment) => {
                found = found || attachment.title === 'Bekanntgaben'
            })
            return found
        },
    },
    methods: {},
}
</script>

<style scoped></style>
