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
            {{ moment(funeralData.service.date).format('DD.MM.YYYY') }}<br />
            {{ funeralData.service.timeText }}<br />
            {{ funeralData.service.locationText }}
            <div v-if="showPastor">
                <Participants :participants="funeralData.service.pastors ?? []" />
            </div>
        </div>
        <div class="col-md-2">
            <b>{{ funeralData.buried_name }}</b
            ><br />
            <div
                v-if="funeralData.dob && funeralData.dod"
                style="font-size: 0.8em"
            >
                {{ moment(String(funeralData.dob)).format('DD.MM.YYYY') }} -
                {{ moment(String(funeralData.dod)).format('DD.MM.YYYY') }} ({{ funeralData.age }})
            </div>
            <div style="font-size: 0.8em">
                {{ funeralData.type }}
            </div>
        </div>
        <div class="col-md-4">
            <div>
                <CheckedProcessItem
                    :check="Boolean(funeralData.appointment)"
                    negative="Trauergespräch noch nicht vereinbart"
                >
                    <template #positive>
                        <a
                            :href="route('funeral.appointment.ical', funeral)"
                            title="In den Kalender übernehmen"
                        >
                            <span class="mdi mdi-calendar" /> Trauergespräch am
                            {{
                                DateTime.fromISO(funeralData.appointment)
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
                    :check="Boolean(funeralData.text)"
                    negative="Predigttext noch nicht eingetragen"
                >
                    <template #positive>
                        <BibleReference
                            title="Predigttext:"
                            :perikope="{ Bibelstelle: funeralData.text }"
                            inline="1"
                        />
                    </template>
                </CheckedProcessItem>
                <CheckedProcessItem
                    :check="Boolean(funeralData.announcement)"
                    negative="Abkündigungstermin noch nicht festgelegt"
                >
                    <template #positive>
                        Abkündigung im GD am
                        {{ moment(String(funeralData.announcement)).locale('de').format('LL') }}
                    </template>
                </CheckedProcessItem>
            </div>
            <div>
                <CheckedProcessItem
                    :check="funeralData.processed"
                    positive="Ins Kirchenbuch eingetragen"
                    negative="Noch nicht ins Kirchenbuch eingetragen"
                />
            </div>
        </div>
        <div class="col-md-3">
            <FileDragReceiver
                :key="Object.keys(funeralData.attachments).length"
                :list="funeralData.attachments"
                multi
                :upload-route="attachmentRoute(funeralData.id)"
                @input="setAttachments"
            >
                <Attachment
                    v-for="(attachment, key) in funeralData.attachments"
                    :key="'attachment_' + key"
                    :attachment="attachment"
                />
                <FakeAttachment
                    :href="route('funeral.form', { funeral: funeralData.id })"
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
                :href="route('funerals.edit', { modelId: funeralData.id })"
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

/**
 * Bestattung mit den Feldern, die für Anzeige und Bearbeitung genutzt werden.
 *
 * @typedef {{
 *   id: string | number,
 *   service: import('../../Calendar/calendarTypes').CalendarService,
 *   buried_name: string,
 *   dob: string | null,
 *   dod: string | null,
 *   age: string | number | null,
 *   type: string,
 *   appointment: string,
 *   text: string,
 *   announcement: string,
 *   processed: boolean,
 *   attachments: import('../../Ui/elements/attachmentTypes').AttachmentRecord[],
 *   [key: string]: unknown
 * }} FuneralView
 */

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
            /** @type { import('vue').PropType<Record<string, unknown>> } */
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
        const source = /** @type {Record<string, unknown>} */ (
            /** @type {unknown} */ (this.funeral)
        )
        /** @type {Record<string, unknown> & { attachments: unknown[] }} */
        const myFuneral = {
            ...source,
            attachments: Array.isArray(source['attachments']) ? source['attachments'] : [],
        }

        return {
            DateTime: DateTime,
            myFuneral,
        }
    },
    computed: {
        /**
         * Normalisiert die Bestattungsdaten für das Template und die Methoden.
         *
         * @returns {FuneralView} Bestattung mit geklärten Feldtypen.
         */
        funeralData() {
            const source = this.myFuneral
            const service = source['service']
            const attachments = source['attachments']
            const buriedName = source['buried_name']
            const dob = source['dob']
            const dod = source['dod']
            const age = source['age']
            const type = source['type']
            return /** @type {FuneralView} */ ({
                ...source,
                id: source['id'] ?? '',
                buried_name: typeof buriedName === 'string' ? buriedName : '',
                dob: typeof dob === 'string' ? dob : null,
                dod: typeof dod === 'string' ? dod : null,
                age: typeof age === 'string' || typeof age === 'number' ? age : null,
                type: typeof type === 'string' ? type : '',
                service: /** @type {import('../../Calendar/calendarTypes').CalendarService} */ (
                    /** @type {unknown} */ (
                        service && typeof service === 'object' && !Array.isArray(service)
                            ? service
                            : {}
                    )
                ),
                appointment: typeof source['appointment'] === 'string' ? source['appointment'] : '',
                text: typeof source['text'] === 'string' ? source['text'] : '',
                announcement:
                    typeof source['announcement'] === 'string' ? source['announcement'] : '',
                processed: Boolean(source['processed']),
                attachments: Array.isArray(attachments)
                    ? /** @type {import('../../Ui/elements/attachmentTypes').AttachmentRecord[]} */ (
                          /** @type {unknown} */ (attachments)
                      )
                    : [],
            })
        },
    },
    methods: {
        /**
         * Baut die Upload-Route für die Anhänge einer Bestattung.
         *
         * @param {string | number} id Kennung der Bestattung.
         * @returns {string} Upload-Route.
         */
        attachmentRoute(id) {
            return route(
                'funeral.attach',
                /** @type {Record<string, unknown>} */ (/** @type {unknown} */ (id)),
            )
        },
        /**
         * Übernimmt die vom Upload zurückgegebenen Anhänge in die Bestattung.
         *
         * @param {unknown} attachments Neue Anhangliste aus dem Upload.
         * @returns {void}
         */
        setAttachments(attachments) {
            this.myFuneral['attachments'] = /** @type {unknown[]} */ (
                /** @type {import('../../Ui/elements/attachmentTypes').AttachmentRecord[]} */ (
                    /** @type {unknown} */ (attachments)
                )
            )
        },
        deleteFuneral() {
            if (
                !confirm(
                    'Willst du diese Beerdigung wirklich in den Papierkorb verschieben? Du kannst sie dort später wiederherstellen.',
                )
            )
                return
            this.$inertia.delete(
                route('funerals.destroy', { modelId: String(this.funeralData.id) }),
                {
                    preserveState: false,
                },
            )
        },
        downloadForm() {
            window.location.href = route('funeral.form', { funeral: this.funeralData.id })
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
