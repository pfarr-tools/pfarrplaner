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
    <div class="baptism row">
        <div
            v-if="showService"
            class="col-md-2"
        >
            {{ moment(baptism.service.date).format('DD.MM.YYYY') }}<br />
            {{ baptism.service.timeText }}<br />
            {{ baptism.service.locationText }}
            <div v-if="showPastor">
                <Participants :participants="baptism.service.pastors" />
            </div>
        </div>
        <div class="col-md-2">
            {{ baptism.candidate_name }}<br />
            <small
                >Fon {{ baptism.candidate_phone }}<br />E-Mail {{ baptism.candidate_email }}</small
            >
        </div>
        <div class="col-md-4">
            <CheckedProcessItem
                :check="baptism.first_contact_on && baptism.first_contact_with"
                negative="Erstkontakt nicht dokumentiert"
            >
                <template #positive>
                    Erstkontakt dokumentiert:
                    <span v-if="baptism.first_contact_on"
                        >{{ moment(baptism.first_contact_on).format('DD.MM.YYYY') }},
                    </span>
                    {{ baptism.first_contact_with }}
                </template>
            </CheckedProcessItem>
            <div>
                <CheckedProcessItem
                    :check="baptism.appointment"
                    negative="Taufgespräch noch nicht vereinbart"
                >
                    <template #positive>
                        Taufgespräch am
                        {{ moment(baptism.appointment).locale('de').format('LLLL') }} Uhr
                    </template>
                </CheckedProcessItem>
            </div>
            <DimissorialCheckItem :parent="baptism" />
            <div>
                <CheckedProcessItem
                    :check="baptism.hasRegistrationForm"
                    positive="Anmeldung aufgenommen und Anmeldeformular erstellt"
                    negative="Anmeldeformular noch nicht erstellt"
                />
                <CheckedProcessItem
                    :check="baptism.signed"
                    positive="Anmeldung unterschrieben"
                    negative="Anmeldung noch nicht unterschrieben"
                />
            </div>
            <div>
                <CheckedProcessItem
                    :check="baptism.text"
                    positive="Taufspruch"
                    negative="Taufspruch noch nicht eingetragen"
                >
                    <template #positive>
                        <BibleReference
                            title="Taufspruch:"
                            :perikope="{ Bibelstelle: myBaptism.text }"
                            inline="1"
                        />
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="baptism.docs_ready"
                    positive="Urkunden erstellt"
                    negative="Urkunden noch nicht erstellt"
                >
                    <template #positive>
                        Urkunden erstellt<small v-if="baptism.docs_where"
                            ><br />Hinterlegt: {{ baptism.docs_where }}</small
                        >
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="baptism.processed"
                    positive="Ins Kirchenbuch eingetragen"
                    negative="Noch nicht ins Kirchenbuch eingetragen"
                />
            </div>
        </div>
        <div class="col-md-3">
            <FileDragReceiver
                :key="Object.keys(myBaptism.attachments).length"
                :list="myBaptism.attachments"
                multi
                :upload-route="route('baptism.attach', myBaptism.id)"
                @input="myBaptism.attachments = $event"
            >
                <Attachment
                    v-for="(attachment, key) in myBaptism.attachments"
                    :key="'attachment' + key"
                    :attachment="attachment"
                />
            </FileDragReceiver>
        </div>
        <div class="col-md-1 text-end">
            <inertia-link
                class="btn btn-sm btn-light"
                title="Taufe bearbeiten"
                :href="route('baptisms.edit', { modelId: baptism.id })"
            >
                <span class="mdi mdi-pencil" />
            </inertia-link>
            <button
                class="btn btn-sm btn-danger"
                title="Taufe löschen"
                @click.prevent="deleteBaptism"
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
import DimissorialCheckItem from '../../RiteEditors/DimissorialCheckItem.vue'

export default {
    name: 'Baptism',
    components: {
        DimissorialCheckItem,
        BibleReference,
        FileDragReceiver,
        Participants,
        Attachment,
        CheckedProcessItem,
    },
    props: {
        baptism: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
        showService: {
            /** @type { import('vue').PropType<any> } */
            type: Boolean,
            default: false,
        },
        showPastor: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            myBaptism: this.baptism,
        }
    },
    methods: {
        deleteBaptism() {
            if (
                !confirm(
                    'Willst du diese Taufe wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('baptisms.destroy', { modelId: this.baptism.id }), {
                preserveState: false,
            })
        },
    },
}
</script>

<style scoped></style>
