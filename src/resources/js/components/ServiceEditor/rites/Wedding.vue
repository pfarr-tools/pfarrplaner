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
            class="col-md-2"
            v-if="showService"
        >
            {{ moment(wedding.service.date).format('DD.MM.YYYY') }}<br />
            {{ wedding.service.timeText }}<br />
            {{ wedding.service.locationText }}
            <div v-if="showPastor">
                <participants :participants="wedding.service.pastors" />
            </div>
        </div>
        <div class="col-md-2">
            <b>{{ wedding.spouse1_name }}</b
            ><br />
            <small>{{ wedding.spouse1_phone }}<br />{{ wedding.spouse1_email }}</small>
            <br />
            <b>{{ wedding.spouse2_name }}</b
            ><br />
            <small>{{ wedding.spouse2_phone }}<br />{{ wedding.spouse2_email }}</small>
        </div>
        <div class="col-md-4">
            <div>
                <checked-process-item
                    :check="wedding.appointment"
                    negative="Traugespräch noch nicht vereinbart"
                >
                    <template #positive>
                        Traugespräch am
                        {{ moment(wedding.appointment).locale('de').format('LLLL') }} Uhr
                    </template>
                </checked-process-item>
            </div>
            <div>
                <checked-process-item
                    :check="hasRegistrationForm"
                    positive="Anmeldeformular erstellt"
                    negative="Anmeldeformular noch nicht erstellt"
                />
                <checked-process-item
                    :check="wedding.signed"
                    positive="Anmeldung unterschrieben"
                    negative="Anmeldung noch nicht unterschrieben"
                />
            </div>
            <checked-process-item
                :check="wedding.text"
                positive="Trautext"
                negative="Trautext noch nicht eingetragen"
            >
                <template #positive>
                    <bible-reference
                        title="Trautext:"
                        :perikope="{ Bibelstelle: wedding.text }"
                        inline="1"
                    />
                </template>
            </checked-process-item>
            <div v-if="wedding.spouse1_needs_dimissorial">
                <checked-process-item
                    v-if="wedding.spouse1_dimissorial_requested"
                    :check="wedding.spouse1_dimissorial_received"
                    :positive="'Dimissoriale für ' + spouseName(1) + ' erhalten'"
                >
                    <template #negative>
                        Dimissoriale für {{ spouseName(1) }} steht noch aus (beantragt am
                        {{ moment(wedding.spouse1_dimissorial_requested).format('DD.MM.YYYY') }})
                    </template>
                </checked-process-item>
                <checked-process-item
                    v-else
                    :check="wedding.spouse1_dimissorial_requested"
                    :negative="'Dimissoriale für ' + spouseName(1) + ' noch nicht beantragt'"
                    positive=""
                />
            </div>
            <div v-if="wedding.spouse2_needs_dimissorial">
                <checked-process-item
                    v-if="wedding.spouse2_dimissorial_requested"
                    :check="wedding.spouse2_dimissorial_received"
                    :positive="'Dimissoriale für ' + spouseName(2) + ' erhalten'"
                >
                    <template #negative>
                        Dimissoriale für {{ spouseName(2) }} steht noch aus (beantragt am
                        {{ moment(wedding.spouse2_dimissorial_requested).format('DD.MM.YYYY') }})
                    </template>
                </checked-process-item>
                <checked-process-item
                    v-else
                    :check="wedding.spouse2_dimissorial_requested"
                    :negative="'Dimissoriale für ' + spouseName(2) + ' noch nicht beantragt'"
                    positive=""
                />
            </div>
            <div v-if="wedding.needs_permission != 0">
                <checked-process-item
                    v-if="wedding.permission_requested"
                    :check="wedding.permission_received"
                    positive="Genehmigung vom Dekanatamt erhalten"
                >
                    <template #negative>
                        Genehmigung vom Dekanatamt steht noch aus (beantragt am
                        {{ moment(wedding.permission_requested).format('DD.MM.YYYY') }})
                    </template>
                </checked-process-item>
                <checked-process-item
                    v-else
                    :check="wedding.permission_requested"
                    negative="Genehmigung des Dekanatamts noch nicht beantragt."
                    positive=""
                />
            </div>
            <div>
                <checked-process-item
                    :check="wedding.docs_ready"
                    positive="Urkunden erstellt"
                    negative="Urkunden noch nicht erstellt"
                >
                    <template #positive>
                        Urkunden erstellt<small v-if="wedding.docs_where"
                            ><br />Hinterlegt: {{ wedding.docs_where }}</small
                        >
                    </template>
                </checked-process-item>
            </div>
            <div>
                <checked-process-item
                    :check="wedding.processed"
                    positive="Ins Kirchenbuch eingetragen"
                    negative="Noch nicht ins Kirchenbuch eingetragen"
                />
            </div>
        </div>
        <div class="col-md-3">
            <file-drag-receiver
                multi
                v-model="myWedding.attachments"
                :upload-route="route('wedding.attach', myWedding.id)"
                :key="Object.keys(myWedding.attachments).length"
            >
                <attachment
                    v-for="(attachment, key, index) in wedding.attachments"
                    :key="'attachment' + key"
                    :attachment="attachment"
                />
            </file-drag-receiver>
        </div>
        <div class="col-md-1 text-end">
            <a
                class="btn btn-sm btn-light"
                title="Trauung bearbeiten"
                :href="route('weddings.edit', { modelId: wedding.id })"
                ><span class="mdi mdi-pencil"></span
            ></a>
            <button
                class="btn btn-sm btn-danger"
                title="Trauung löschen"
                @click.prevent="deleteWedding"
            >
                <span class="mdi mdi-delete"></span>
            </button>
        </div>
    </div>
</template>

<script>
import CheckedProcessItem from '../../Ui/elements/CheckedProcessItem.vue'
import Attachment from '../../Ui/elements/Attachment.vue'
import DetailsInfo from '../../Service/DetailsInfo.vue'
import Participants from '../../Calendar/Service/Participants.vue'
import FileDragReceiver from '../../Ui/elements/FileDragReceiver.vue'
import BibleReference from '../../LiturgyEditor/Elements/BibleReference.vue'

export default {
    name: 'Wedding',
    components: {
        BibleReference,
        FileDragReceiver,
        Participants,
        DetailsInfo,
        Attachment,
        CheckedProcessItem,
    },
    computed: {
        hasRegistrationForm() {
            var found = false
            /** @type {import('../types').ServiceAttachment[]} */
            const attachments = this.myWedding.attachments || []
            attachments.forEach((attachment) => {
                found = found || attachment.title == 'Anmeldeformular'
            })
            return found
        },
    },
    data() {
        return {
            myWedding: this.wedding,
        }
    },
    props: ['wedding', 'showService', 'showPastor'],
    methods: {
        deleteWedding() {
            if (
                !confirm(
                    'Willst du diese Trauung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('weddings.destroy', { modelId: this.wedding.id }), {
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
            const parts = fullName.split(', ')
            return parts[1] + ' ' + parts[0]
        },
    },
}
</script>

<style scoped></style>
