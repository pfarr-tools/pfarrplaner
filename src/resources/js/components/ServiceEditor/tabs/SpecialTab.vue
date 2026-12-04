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
                <FormCheck
                    v-model="myService.baptism"
                    name="baptism"
                    label="Dies ist ein Taufgottesdienst."
                />
            </div>
            <div class="col-md-6">
                <FormCheck
                    v-model="myService.eucharist"
                    name="eucharist"
                    label="Dies ist ein Abendmahlsgottesdienst."
                />
            </div>
        </div>
        <hr />
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    v-model="myService.title"
                    name="title"
                    label="Abweichender Titel"
                    help="z.B. für öffentliche Listen"
                />
            </div>
            <div class="col-md-6">
                <FormInput
                    v-model="myService.description"
                    name="description"
                    label="Anmerkungen"
                    help="Wird als Beschreibung in öffentlichen Listen angezeigt"
                />
            </div>
        </div>
        <FormTextarea
            v-model="myService.announcements"
            name="announcements"
            label="Zusätzliche Bekanntgaben"
            help="Bekanntgaben, die über die automatisch erstellte Terminliste hinausgehen."
        />
        <hr />
        <FormTextarea
            v-model="myService.internal_remarks"
            name="internal_remarks"
            label="Interne Anmerkungen"
            help="Diese Anmerkungen werden nirgends veröffentlicht, sondern sind nur hier zu sehen."
            pre-label="eye-slash"
        />
        <div class="row">
            <div class="col-md-6">
                <FormSelectize
                    v-model="myService.tags"
                    name="tags"
                    label="Kennzeichnungen"
                    help="Kennzeichnungen z.B. für den Gemeindebrief"
                    :items="tags"
                />
            </div>
            <div class="col-md-6">
                <FormSelectize
                    v-model="myService.service_groups"
                    name="service_groups"
                    label="Dieser Gottesdienst gehört zu folgenden Gruppen"
                    help="Gruppen z.B. für den Gemeindebrief"
                    :items="serviceGroups"
                />
            </div>
        </div>
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'

/**
 * Gottesdienst mit den im Register „Spezielles“ bearbeiteten Feldern.
 *
 * @typedef {Object} SpecialService
 * @property {unknown} baptism Kennzeichen eines Taufgottesdienstes.
 * @property {unknown} eucharist Kennzeichen eines Abendmahlsgottesdienstes.
 * @property {string | number | null} title Abweichender Titel für öffentliche Listen.
 * @property {string | number | null} description Anmerkungen für öffentliche Listen.
 * @property {unknown} announcements Zusätzliche Bekanntgaben.
 * @property {unknown} internal_remarks Interne Anmerkungen.
 * @property {unknown} tags Kennzeichnungen des Gottesdienstes.
 * @property {unknown} service_groups Zugeordnete Gottesdienstgruppen.
 */

export default {
    name: 'SpecialTab',
    components: {
        FormSelectize,
        FormTextarea,
        FormInput,
        FormCheck,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        tags: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Standardwert für die Liste der Schlagwörter. */
            default: () => [],
        },
        serviceGroups: {
            type: Array,
            /** Standardwert für die Liste der Gottesdienstgruppen. */
            default: () => [],
        },
    },
    emits: ['update:service'],
    data() {
        return {
            myService: /** @type {SpecialService} */ (/** @type {unknown} */ ({ ...this.service })),
        }
    },
    watch: {
        myService: {
            deep: true,
            handler(newService) {
                this.$emit('update:service', newService)
            },
        },
    },
    methods: {},
}
</script>

<style scoped></style>
