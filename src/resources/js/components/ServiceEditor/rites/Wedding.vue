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
    <div class="wedding row">
        <div
            v-if="showService"
            class="col-md-2"
        >
            {{ moment(w.service.date).format('DD.MM.YYYY') }}<br />
            {{ w.service.timeText }}<br />
            {{ w.service.locationText }}
            <div v-if="showPastor">
                <Participants :participants="w.service.pastors || []" />
            </div>
        </div>
        <div class="col-md-2">
            <b>{{ w.spouse1_name }}</b
            ><br />
            <small>{{ w.spouse1_phone }}<br />{{ w.spouse1_email }}</small>
            <br />
            <b>{{ w.spouse2_name }}</b
            ><br />
            <small>{{ w.spouse2_phone }}<br />{{ w.spouse2_email }}</small>
        </div>
        <div class="col-md-4">
            <div>
                <CheckedProcessItem
                    :check="asChecked(w.appointment)"
                    negative="Traugespräch noch nicht vereinbart"
                >
                    <template #positive>
                        Traugespräch am
                        {{ moment(w.appointment).locale('de').format('LLLL') }} Uhr
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="hasRegistrationForm"
                    positive="Anmeldeformular erstellt"
                    negative="Anmeldeformular noch nicht erstellt"
                />
                <CheckedProcessItem
                    :check="asChecked(w.signed)"
                    positive="Anmeldung unterschrieben"
                    negative="Anmeldung noch nicht unterschrieben"
                />
            </div>
            <CheckedProcessItem
                :check="asChecked(w.text)"
                positive="Trautext"
                negative="Trautext noch nicht eingetragen"
            >
                <template #positive>
                    <BibleReference
                        title="Trautext:"
                        :perikope="{ Bibelstelle: w.text || '' }"
                        inline="1"
                    />
                </template>
            </CheckedProcessItem>
            <div v-if="w.spouse1_needs_dimissorial">
                <CheckedProcessItem
                    v-if="w.spouse1_dimissorial_requested"
                    :check="asChecked(w.spouse1_dimissorial_received)"
                    :positive="'Dimissoriale für ' + spouseName(1) + ' erhalten'"
                >
                    <template #negative>
                        Dimissoriale für {{ spouseName(1) }} steht noch aus (beantragt am
                        {{ moment(w.spouse1_dimissorial_requested).format('DD.MM.YYYY') }})
                    </template>
                </CheckedProcessItem>
                <CheckedProcessItem
                    v-else
                    :check="asChecked(w.spouse1_dimissorial_requested)"
                    :negative="'Dimissoriale für ' + spouseName(1) + ' noch nicht beantragt'"
                    positive=""
                />
            </div>
            <div v-if="w.spouse2_needs_dimissorial">
                <CheckedProcessItem
                    v-if="w.spouse2_dimissorial_requested"
                    :check="asChecked(w.spouse2_dimissorial_received)"
                    :positive="'Dimissoriale für ' + spouseName(2) + ' erhalten'"
                >
                    <template #negative>
                        Dimissoriale für {{ spouseName(2) }} steht noch aus (beantragt am
                        {{ moment(w.spouse2_dimissorial_requested).format('DD.MM.YYYY') }})
                    </template>
                </CheckedProcessItem>
                <CheckedProcessItem
                    v-else
                    :check="asChecked(w.spouse2_dimissorial_requested)"
                    :negative="'Dimissoriale für ' + spouseName(2) + ' noch nicht beantragt'"
                    positive=""
                />
            </div>
            <div v-if="w.needs_permission != 0">
                <CheckedProcessItem
                    v-if="w.permission_requested"
                    :check="asChecked(w.permission_received)"
                    positive="Genehmigung vom Dekanatamt erhalten"
                >
                    <template #negative>
                        Genehmigung vom Dekanatamt steht noch aus (beantragt am
                        {{ moment(w.permission_requested).format('DD.MM.YYYY') }})
                    </template>
                </CheckedProcessItem>
                <CheckedProcessItem
                    v-else
                    :check="asChecked(w.permission_requested)"
                    negative="Genehmigung des Dekanatamts noch nicht beantragt."
                    positive=""
                />
            </div>
            <div>
                <CheckedProcessItem
                    :check="asChecked(w.docs_ready)"
                    positive="Urkunden erstellt"
                    negative="Urkunden noch nicht erstellt"
                >
                    <template #positive>
                        Urkunden erstellt<small v-if="w.docs_where"
                            ><br />Hinterlegt: {{ w.docs_where }}</small
                        >
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="asChecked(w.processed)"
                    positive="Ins Kirchenbuch eingetragen"
                    negative="Noch nicht ins Kirchenbuch eingetragen"
                />
            </div>
        </div>
        <div class="col-md-3">
            <FileDragReceiver
                :key="Object.keys(myWedding.attachments).length"
                :list="myWedding.attachments"
                multi
                :upload-route="route('wedding.attach', [myWedding.id])"
                @input="myWedding.attachments = $event"
            >
                <Attachment
                    v-for="(attachment, key) in myWedding.attachments"
                    :key="'attachment' + key"
                    :attachment="attachment"
                />
            </FileDragReceiver>
        </div>
        <div class="col-md-1 text-end">
            <a
                class="btn btn-sm btn-light"
                title="Trauung bearbeiten"
                :href="route('weddings.edit', { modelId: w.id })"
                ><span class="mdi mdi-pencil"
            /></a>
            <button
                class="btn btn-sm btn-danger"
                title="Trauung löschen"
                @click.prevent="deleteWedding"
            >
                <span class="mdi mdi-delete" />
            </button>
        </div>
    </div>
</template>

<script>
import CheckedProcessItem from '../../Ui/elements/CheckedProcessItem.vue'
import Attachment from '../../Ui/elements/Attachment.vue'
import Participants from '../../Calendar/Service/Participants.vue'
import FileDragReceiver from '../../Ui/elements/FileDragReceiver.vue'
import BibleReference from '../../LiturgyEditor/Elements/BibleReference.vue'

/** @typedef {import('../../../Pages/Rites/Types/RiteTypes').WeddingFormData} WeddingRecord */

export default {
    name: 'Wedding',
    components: {
        BibleReference,
        FileDragReceiver,
        Participants,
        Attachment,
        CheckedProcessItem,
    },
    props: {
        wedding: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        showService: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        showPastor: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            myWedding: /** @type {WeddingRecord} */ (/** @type {unknown} */ (this.wedding)),
        }
    },
    computed: {
        /**
         * Liefert die Trauung mit dem Vertragstyp der Riten-Formulare.
         *
         * @returns {WeddingRecord} Trauungsdatensatz.
         */
        w() {
            return this.myWedding
        },
        hasRegistrationForm() {
            let found = false
            const attachments = this.myWedding.attachments || []
            attachments.forEach((attachment) => {
                found = found || attachment.title === 'Anmeldeformular'
            })
            return found
        },
    },
    methods: {
        /**
         * Wandelt Datenfelder für die Wahrheitsprüfung der Fortschrittsanzeige um.
         *
         * @param {unknown} value Wert aus dem Trauungsdatensatz.
         * @returns {boolean} Wahrheitswert des Feldes.
         */
        asChecked(value) {
            return Boolean(value)
        },
        deleteWedding() {
            if (
                !confirm(
                    'Willst du diese Trauung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('weddings.destroy', { modelId: this.myWedding.id }), {
                preserveState: false,
            })
        },
        /**
         * Format the surname and given name of one spouse.
         *
         * @param {1 | 2} index Number of the spouse.
         * @returns {string} Formatted name.
         */
        spouseName(index) {
            const fullName = index === 1 ? this.myWedding.spouse1_name : this.myWedding.spouse2_name
            /** @type {string[]} Namensteile des Ehepartners. */
            const parts = (fullName || '').split(', ')
            return parts[1] + ' ' + parts[0]
        },
    },
}
</script>

<style scoped></style>
