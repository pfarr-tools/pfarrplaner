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
    <div class="funeral row">
        <div
            v-if="showService"
            class="col-md-2"
        >
            {{ moment(funeral.service.date).format('DD.MM.YYYY') }}<br />
            {{ funeral.service.timeText }}<br />
            {{ funeral.service.locationText }}
            <div v-if="showPastor">
                <Participants :participants="funeral.service.pastors" />
            </div>
        </div>
        <div class="col-md-2">
            <b>{{ funeral.buried_name }}</b
            ><br />
            <div
                v-if="funeral.dob && funeral.dod"
                style="font-size: 0.8em"
            >
                {{ moment(funeral.dob).format('DD.MM.YYYY') }} -
                {{ moment(funeral.dod).format('DD.MM.YYYY') }} ({{ funeral.age }})
            </div>
            <div style="font-size: 0.8em">
                {{ funeral.type }}
            </div>
        </div>
        <div class="col-md-4">
            <div>
                <CheckedProcessItem
                    :check="funeral.appointment"
                    negative="Trauergespräch noch nicht vereinbart"
                >
                    <template #positive>
                        <a
                            :href="route('funeral.appointment.ical', funeral)"
                            title="In den Kalender übernehmen"
                        >
                            <span class="mdi mdi-calendar" /> Trauergespräch am
                            {{
                                DateTime.fromISO(funeral.appointment)
                                    .setZone('Europe/Berlin', { keepLocalTime: true })
                                    .setLocale('de')
                                    .toLocaleString(DateTime.DATETIME_SHORT)
                            }}
                            Uhr
                        </a>
                    </template>
                </CheckedProcessItem>
                <DimissorialCheckItem :parent="funeral" />
                <CheckedProcessItem
                    :check="funeral.text"
                    negative="Predigttext noch nicht eingetragen"
                >
                    <template #positive>
                        <BibleReference
                            title="Predigttext:"
                            :perikope="{ Bibelstelle: funeral.text }"
                            inline="1"
                        />
                    </template>
                </CheckedProcessItem>
                <CheckedProcessItem
                    :check="funeral.announcement"
                    negative="Abkündigungstermin noch nicht festgelegt"
                >
                    <template #positive>
                        Abkündigung im GD am
                        {{ moment(funeral.announcement).locale('de').format('LL') }}
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="funeral.processed"
                    positive="Ins Kirchenbuch eingetragen"
                    negative="Noch nicht ins Kirchenbuch eingetragen"
                />
            </div>
        </div>
        <div class="col-md-3">
            <FileDragReceiver
                :key="Object.keys(myFuneral.attachments).length"
                :list="myFuneral.attachments"
                multi
                :upload-route="route('funeral.attach', funeral.id)"
                @input="myFuneral.attachments = $event"
            >
                <Attachment
                    v-for="(attachment, key) in funeral.attachments"
                    :key="'attachment_' + key"
                    :attachment="attachment"
                />
                <FakeAttachment
                    :href="route('funeral.form', { funeral: funeral.id })"
                    title="Formular für Kirchenregisteramt"
                    extension="pdf"
                    icon="mdi mdi-file-pdf-box"
                    size="ca. 135 kB"
                />
            </FileDragReceiver>
        </div>
        <div class="col-md-1 text-end">
            <a
                class="btn btn-sm btn-light"
                title="Bestattung bearbeiten"
                :href="route('funerals.edit', { modelId: funeral.id })"
                ><span class="mdi mdi-pencil"
            /></a>
            <button
                class="btn btn-sm btn-danger"
                title="Bestattung löschen"
                @click.prevent="deleteFuneral"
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
import FakeAttachment from '../../Ui/elements/FakeAttachment.vue'
import FileDragReceiver from '../../Ui/elements/FileDragReceiver.vue'
import BibleReference from '../../LiturgyEditor/Elements/BibleReference.vue'
import DimissorialCheckItem from '../../RiteEditors/DimissorialCheckItem.vue'
import { DateTime } from 'luxon'

export default {
    name: 'Funeral',
    components: {
        DimissorialCheckItem,
        BibleReference,
        FileDragReceiver,
        FakeAttachment,
        Participants,
        Attachment,
        CheckedProcessItem,
    },
    props: {
        funeral: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
        showService: {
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
            myFuneral: this.funeral,
            DateTime: DateTime,
        }
    },
    methods: {
        deleteFuneral() {
            if (
                !confirm(
                    'Willst du diese Beerdigung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(route('funerals.destroy', { modelId: this.funeral.id }), {
                preserveState: false,
            })
        },
        downloadForm() {
            window.location.href = route('funeral.form', { funeral: this.funeral.id })
        },
    },
}
</script>

<style scoped>
.attachment {
    width: 100%;
    text-align: left;
    margin-bottom: 0.25rem;
    vertical-align: middle;
}

.mdi-download {
    margin-right: 20px;
    color: gray;
}
</style>
