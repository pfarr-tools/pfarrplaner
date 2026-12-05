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
    <div class="sermon-editor h-100">
        <admin-layout
            title="Predigt bearbeiten"
            no-content-scroll
        >
            <template #navbar-left>
                <button
                    class="btn btn-primary"
                    @click.prevent="saveSermon"
                >
                    Speichern</button
                >&nbsp;
                <a
                    v-if="editedSermon.id"
                    class="btn btn-light"
                    :href="route('sermon.reader', { sermon: editedSermon.id })"
                    target="_blank"
                    title="Zur Leseansicht"
                >
                    <span class="mdi mdi-text-box-outline" /> Zur Leseansicht
                </a>
            </template>
            <template #navbar-right>
                <div
                    v-if="currentService?.isEditable"
                    class="btn-group calendar-mode-toggle"
                    role="group"
                    aria-label="Ansicht umschalten"
                >
                    <div
                        class="btn-group"
                        role="group"
                    >
                        <button
                            type="button"
                            class="btn btn-outline-secondary dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            title="Gottesdienst bearbeiten"
                        >
                            <span class="mdi mdi-pencil me-1" />
                            <span class="d-none d-xl-inline">Bearbeiten</span>
                            <span
                                v-if="services.length"
                                class="ms-1 badge badge-primary"
                                >{{ services.length }}</span
                            >
                        </button>
                        <ul class="dropdown-menu">
                            <li
                                v-for="svc in services"
                                :key="svc.slug"
                            >
                                <inertia-link
                                    class="dropdown-item"
                                    :href="route('service.edit', { service: svc.slug })"
                                >
                                    {{ svc.titleText }},
                                    {{ moment(svc.date).format('DD.MM.YYYY') }},
                                    {{ svc.locationText }}
                                </inertia-link>
                            </li>
                        </ul>
                    </div>
                    <div
                        class="btn-group"
                        role="group"
                    >
                        <button
                            type="button"
                            class="btn btn-outline-secondary dropdown-toggle"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                            title="Liturgie bearbeiten"
                        >
                            <span class="mdi mdi-view-list me-1" />
                            <span class="d-none d-xl-inline">Liturgie</span>
                            <span
                                v-if="services.length"
                                class="ms-1 badge badge-primary"
                                >{{ services.length }}</span
                            >
                        </button>
                        <ul class="dropdown-menu">
                            <li
                                v-for="svc in services"
                                :key="svc.slug"
                            >
                                <inertia-link
                                    class="dropdown-item"
                                    :href="route('liturgy.editor', { service: svc.slug })"
                                >
                                    {{ svc.titleText }},
                                    {{ moment(svc.date).format('DD.MM.YYYY') }},
                                    {{ svc.locationText }}
                                </inertia-link>
                            </li>
                        </ul>
                    </div>
                    <button
                        class="btn btn-secondary"
                        href="#"
                    >
                        <span class="mdi mdi-microphone me-1" />
                        <span class="d-none d-xl-inline">Predigt</span>
                    </button>
                    <inertia-link
                        v-if="currentService?.slug"
                        class="btn btn-outline-secondary"
                        :href="route('service.ads', [currentService.slug])"
                        title="Werbung bearbeiten"
                    >
                        <span class="mdi mdi-bullhorn me-1" />
                        <span class="d-none d-xl-inline">Werbung</span>
                    </inertia-link>
                </div>
            </template>
            <form
                id="formSermon"
                class="sermon-editor__form"
                @submit.prevent="saveSermon"
            >
                <div class="row g-3 sermon-editor__layout">
                    <div class="col-md-4 d-flex flex-column min-h-0 sermon-editor__column">
                        <div class="overflow-auto min-h-0 h-100">
                            <Card class="shadow-sm sermon-editor__card">
                                <div class="card-header bg-white border-bottom">
                                    Predigtinformationen
                                </div>
                                <CardBody class="sermon-editor__sidebar">
                                    <FormInput
                                        id="sermonTitle"
                                        v-model="editedSermon.title"
                                        label="Titel"
                                    />
                                    <FormInput
                                        id="sermonSubtitle"
                                        v-model="editedSermon.subtitle"
                                        label="Untertitel"
                                    />
                                    <FormInput
                                        id="sermonSeries"
                                        v-model="editedSermon.series"
                                        label="Reihe"
                                    />
                                    <FormTextarea
                                        id="sermonSummary"
                                        v-model="editedSermon.summary"
                                        label="Zusammenfassung"
                                        class="mb-2"
                                    />
                                    <FormBibleReferenceInput
                                        :key="referenceCopied"
                                        v-model="editedSermon.reference"
                                        name="reference"
                                        label="Predigttext"
                                        :sources="textSources"
                                    />
                                </CardBody>
                            </Card>
                        </div>
                    </div>
                    <div
                        class="col-md-8 d-flex flex-column min-h-0 overflow-hidden sermon-editor__column"
                    >
                        <Card class="h-100 shadow-sm sermon-editor__card overflow-hidden">
                            <div class="card-header bg-white border-bottom">
                                <div
                                    v-if="editorText"
                                    class="d-flex flex-wrap align-items-center gap-2"
                                >
                                    <strong class="me-2">Predigttext</strong>
                                </div>
                            </div>
                            <CardBody class="d-flex flex-column min-h-0 p-0">
                                <div
                                    v-if="editorText"
                                    class="tiptap-toolbar btn-toolbar flex-wrap"
                                >
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-1"
                                        :class="{ active: editorText.isActive('bold') }"
                                        title="Fett"
                                        @click.prevent="
                                            editorText.chain().focus().toggleBold().run()
                                        "
                                    >
                                        <b>B</b>
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-1"
                                        :class="{ active: editorText.isActive('italic') }"
                                        title="Kursiv"
                                        @click.prevent="
                                            editorText.chain().focus().toggleItalic().run()
                                        "
                                    >
                                        <i>I</i>
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-2"
                                        :class="{ active: editorText.isActive('underline') }"
                                        title="Unterstrichen"
                                        @click.prevent="
                                            editorText.chain().focus().toggleUnderline().run()
                                        "
                                    >
                                        <u>U</u>
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-1"
                                        :class="{
                                            active: editorText.isActive('heading', { level: 1 }),
                                        }"
                                        title="Überschrift"
                                        @click.prevent="
                                            editorText
                                                .chain()
                                                .focus()
                                                .toggleHeading({ level: 1 })
                                                .run()
                                        "
                                    >
                                        H1
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-2"
                                        :class="{ active: editorText.isActive('blockquote') }"
                                        title="Zitat"
                                        @click.prevent="
                                            editorText.chain().focus().toggleBlockquote().run()
                                        "
                                    >
                                        &ldquo;
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-1"
                                        :class="{ active: editorText.isActive('orderedList') }"
                                        title="Nummerierte Liste"
                                        @click.prevent="
                                            editorText.chain().focus().toggleOrderedList().run()
                                        "
                                    >
                                        1.
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-2"
                                        :class="{ active: editorText.isActive('bulletList') }"
                                        title="Aufzählung"
                                        @click.prevent="
                                            editorText.chain().focus().toggleBulletList().run()
                                        "
                                    >
                                        &bull;
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-2"
                                        title="Formatierung entfernen"
                                        @click.prevent="
                                            editorText
                                                .chain()
                                                .focus()
                                                .unsetAllMarks()
                                                .clearNodes()
                                                .run()
                                        "
                                    >
                                        &#10005;
                                    </button>
                                    <button
                                        class="btn btn-sm btn-outline-secondary me-2"
                                        title="Bibeltext hinzufügen"
                                        @click.prevent="insertBible()"
                                    >
                                        <span class="mdi mdi-book-open-variant" />
                                    </button>
                                    <template v-if="funerals.length">
                                        <button
                                            v-for="(funeral, funeralIndex) in funerals"
                                            :key="funeralIndex"
                                            type="button"
                                            class="btn btn-sm btn-outline-secondary me-2"
                                            :title="
                                                'Lebenslauf von ' +
                                                funeral.buried_name +
                                                ' einfügen'
                                            "
                                            @click="insertFuneralStory(funeral)"
                                        >
                                            <span class="mdi mdi-text me-1" />
                                            {{ funeral.buried_name }}
                                        </button>
                                    </template>
                                    <div class="ms-auto d-flex align-items-center">
                                        <TextStats
                                            :key="textUpdated"
                                            :text="editedSermon.text"
                                            speech-time-label="ca. "
                                        />
                                    </div>
                                </div>
                                <div class="editor-scroll-area">
                                    <EditorContent
                                        :editor="editorText"
                                        class="form-control tiptap-editor border-0 rounded-0"
                                    />
                                </div>
                            </CardBody>
                        </Card>
                    </div>
                </div>
            </form>
        </admin-layout>
    </div>
</template>

<script>
import { markRaw } from 'vue'
import { Editor, EditorContent } from '@tiptap/vue-3'
import StarterKit from '@tiptap/starter-kit'
import Underline from '@tiptap/extension-underline'
import Placeholder from '@tiptap/extension-placeholder'

import TextStats from '../components/LiturgyEditor/Elements/TextStats.vue'
import Card from '../components/Ui/cards/card.vue'
import CardBody from '../components/Ui/cards/cardBody.vue'
import FormBibleReferenceInput from '../components/Ui/forms/FormBibleReferenceInput.vue'
import { getTextSources } from '../libraries/TextSources'
import { suggestSermonSeries } from '../libraries/sermonSeries'
import FormTextarea from '../components/Ui/forms/FormTextarea.vue'
import FormInput from '../components/Ui/forms/FormInput.vue'

/**
 * @typedef {import('../components/LiturgyEditor/Types/LiturgyEditorTypes').RiteEvent} RiteEvent
 */

/**
 * @typedef {Object} SermonService
 * @property {number} [id] Nummer des Gottesdienstes.
 * @property {string} slug URL-Slug des Gottesdienstes.
 * @property {string} date Datum des Gottesdienstes.
 * @property {Record<string, unknown>} [liturgicalInfo] Liturgische Angaben des Gottesdienstes.
 * @property {string} [titleText] Titel des Gottesdienstes.
 * @property {string} [locationText] Ort des Gottesdienstes.
 * @property {boolean} [isEditable] Bearbeitungsrechte des Benutzers.
 * @property {RiteEvent[]} funerals Beerdigungen des Gottesdienstes.
 */

/**
 * @typedef {Object} EditedSermon
 * @property {number} [id] Nummer der bereits gespeicherten Predigt.
 * @property {string} title Titel der Predigt.
 * @property {string} subtitle Untertitel der Predigt.
 * @property {string} reference Predigttext.
 * @property {string} series Predigtreihe.
 * @property {string} summary Zusammenfassung.
 * @property {string} text Predigttext im HTML-Format.
 * @property {string} image Bild der Predigt.
 * @property {string} notes_header Kopfzeile der Notizen.
 * @property {string} key_points Kernpunkte.
 * @property {string} questions Fragen.
 * @property {string} literature Literaturhinweise.
 * @property {string} audio_recording Audioaufzeichnung.
 * @property {string} video_url Videolink.
 * @property {string} external_url Externer Link.
 * @property {boolean} cc_license Creative-Commons-Lizenz.
 * @property {boolean} permit_handouts Handouts erlauben.
 */

export default {
    name: 'SermonEditor',
    components: {
        FormInput,
        FormTextarea,
        FormBibleReferenceInput,
        CardBody,
        Card,
        TextStats,
        EditorContent,
    },
    props: {
        sermon: {
            /** @type {import('vue').PropType<EditedSermon | null>} */
            type: Object,
            default: null,
        },
        services: {
            /** @type {import('vue').PropType<SermonService[]>} */
            type: Array,

            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        service: {
            /** @type {import('vue').PropType<SermonService | null>} */
            type: Object,
            default: null,
        },
    },
    data() {
        const emptySermon = /** @type {EditedSermon} */ ({
            title: '',
            subtitle: '',
            reference: '',
            series: '',
            summary: '',
            text: '',
            image: '',
            notes_header: '',
            key_points: '',
            questions: '',
            literature: '',
            audio_recording: '',
            video_url: '',
            external_url: '',
            cc_license: false,
            permit_handouts: false,
        })
        const currentService = this.service || this.services?.[0] || null
        if (!this.sermon) {
            emptySermon.series = suggestSermonSeries(
                currentService?.liturgicalInfo,
                currentService?.date,
            )
        }

        const editedSermon = /** @type {EditedSermon} */ (this.sermon || emptySermon)
        if (null === editedSermon.text) editedSermon.text = ''

        const allServices = /** @type {SermonService[]} */ (
            this.services?.length ? this.services : [currentService].filter(Boolean)
        )
        let textSources = /** @type {Record<string, string>} */ ({})
        allServices.forEach((thisService) => {
            const theseTextSources = getTextSources(thisService)
            textSources = {
                ...theseTextSources,
                ...textSources,
            }
        })

        const component = /** @type {{ textUpdated: number }} */ (/** @type {unknown} */ (this))

        return {
            referenceCopied: 0,
            textUpdated: 0,
            editedSermon: editedSermon,
            fileUpload: /** @type {File | null} */ (null),
            removeImage: false,
            textSources,
            editorText: markRaw(
                new Editor({
                    content: editedSermon.text,
                    extensions: [
                        StarterKit,
                        Underline,
                        Placeholder.configure({
                            placeholder: 'Schreibe hier den Text deiner Predigt hin...',
                        }),
                    ],

                    /**
                     * Wird beim Aktualisieren des Editors aufgerufen und übernimmt den geänderten Text.
                     */
                    onUpdate: ({ editor }) => {
                        editedSermon.text = editor.getHTML()
                        component.textUpdated++
                    },
                }),
            ),
            editorLiterature: markRaw(
                new Editor({
                    content: editedSermon.literature,
                    extensions: [
                        StarterKit,
                        Placeholder.configure({
                            placeholder: 'Hier gibt es Platz z.B. für eine Literaturliste...',
                        }),
                    ],

                    /**
                     * Wird beim Aktualisieren des Editors aufgerufen und übernimmt den geänderten Text.
                     */
                    onUpdate: ({ editor }) => {
                        editedSermon.literature = editor.getHTML()
                    },
                }),
            ),
        }
    },
    computed: {
        /**
         * Ermittelt den Gottesdienst, zu dem die Predigt aktuell gehört.
         *
         * @returns {SermonService | null} Aktueller Gottesdienst.
         */
        currentService() {
            return this.service || this.services?.[0] || null
        },
        /**
         * Sammelt alle Beerdigungen der mit der Predigt verknüpften Gottesdienste.
         *
         * @returns {RiteEvent[]} Beerdigungen mit Lebensläufen.
         */
        funerals() {
            const f = /** @type {RiteEvent[]} */ ([])
            this.services.forEach((s) => {
                if (s.funerals.length > 0) {
                    s.funerals.forEach((funeral) => {
                        f.push(funeral)
                    })
                }
            })
            return f
        },
    },
    beforeUnmount() {
        this.editorText.destroy()
        this.editorLiterature.destroy()
    },
    methods: {
        /**
         * Überträgt die Predigt samt Bild an den Server.
         *
         * @returns {void}
         */
        saveSermon() {
            const form = /** @type {HTMLFormElement | null} */ (
                document.getElementById('formSermon')
            )
            const formData = new FormData(form || undefined)
            for (const [key, value] of Object.entries(this.editedSermon)) {
                if (key !== 'image') {
                    formData.append(key, value ? String(value) : '')
                }
            }
            if (!formData.has('cc_license')) formData.append('cc_license', '0')
            if (!formData.has('permit_handouts')) formData.append('permit_handouts', '0')
            if (this.removeImage) formData.append('remove_image', '1')
            if (this.fileUpload) {
                formData.append('image', this.fileUpload)
            }
            const service = this.currentService
            if (!service) return
            if (undefined === this.editedSermon.id) {
                this.$inertia.post(route('sermon.store', { service: service.slug }), formData, {
                    headers: { 'Content-Type': 'multipart/form-data' },
                    preserveState: false,
                })
            } else {
                formData.append('_method', 'PATCH')
                this.$inertia.post(
                    route('sermon.update', { sermon: this.editedSermon.id }),
                    formData,
                    {
                        headers: { 'Content-Type': 'multipart/form-data' },
                        preserveState: false,
                    },
                )
            }
        },
        /**
         * Trennt die Predigt von einem Gottesdienst.
         *
         * @param {SermonService} service Zu trennender Gottesdienst.
         * @returns {void}
         */
        uncoupleService(service) {
            if (
                this.services.length > 1 ||
                confirm(
                    'Diese Predigt ist nur mit einem Gottesdienst verbunden. Wenn du diese Verbindung trennst, wird die Predigt gelöscht. Willst du das wirklich?',
                )
            ) {
                this.$inertia.delete(route('sermon.uncouple', { service: service.slug }), {
                    preserveState: false,
                })
            }
        },
        /**
         * Übernimmt das ausgewählte Bild in den Formularstatus.
         *
         * @param {Event} event Change-Event der Dateiauswahl.
         * @returns {void}
         */
        setImage(event) {
            const input = /** @type {HTMLInputElement | null} */ (event.target)
            this.fileUpload = input?.files?.[0] || null
        },
        /**
         * Fügt Text an der aktuellen Position im Editor ein.
         *
         * @param {import('@tiptap/vue-3').Editor} editor Zu bearbeitender Editor.
         * @param {string} text Einzufügender Text.
         * @returns {void}
         */
        insertText(editor, text) {
            if (text) editor.chain().focus().insertContent(text).run()
        },
        /**
         * Fragt eine Bibelstelle ab und fügt den gefundenen Text ein.
         *
         * @returns {void}
         */
        insertBible() {
            const reference = window.prompt('Welche Bibelstelle möchtest du einfügen?')
            window.axios
                .get(
                    route('bible.text', {
                        reference: reference,
                        showReference: 1,
                        showVerseNumbers: 0,
                    }),
                )
                .then((result) => {
                    if (result.data.text) {
                        this.insertText(this.editorText, result.data.text)
                    } else {
                        alert('Zu dieser Stellenangabe konnte kein Text gefunden werden.')
                    }
                })
        },
        /**
         * Übernimmt die ausgewählte Bibelstelle in die Predigt.
         *
         * @param {string} ref Bibelstellenangabe.
         * @returns {void}
         */
        setSermonReference(ref) {
            this.editedSermon.reference = ref
            this.referenceCopied++
        },
        /**
         * Fügt den Lebenslauf einer beerdigten Person in die Predigt ein.
         *
         * @param {RiteEvent} funeral Beerdigung mit Lebenslauf.
         * @returns {void}
         */
        insertFuneralStory(funeral) {
            this.editorText
                .chain()
                .focus()
                .insertContent(funeral['life'] || '')
                .run()
        },
    },
}
</script>

<style scoped>
.min-h-0 {
    min-height: 0 !important;
}

.sermon-editor,
.sermon-editor :deep(main.admin-content) {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
}

.sermon-editor__form {
    display: flex;
    flex: 1 1 auto;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
}

.sermon-editor__layout {
    flex: 1 1 auto;
    height: 100%;
    min-height: 0;
    overflow: hidden;
}

.sermon-editor__column {
    height: 100%;
    min-height: 0;
    overflow: hidden;
}

.sermon-editor__card {
    display: flex;
    flex-direction: column;
    height: 100%;
    min-height: 0;
    overflow: hidden;
}

.sermon-editor__sidebar {
    background-color: #f8f9fa;
    flex: 1 1 auto;
    overflow-y: auto;
}

.editor-scroll-area {
    flex: 1 1 auto;
    overflow-y: auto;
    min-height: 0;
}

:deep(.tiptap-editor) {
    min-height: 100%;
    overflow: hidden;
}

:deep(.ProseMirror) {
    font-family: inherit;
    font-weight: normal;
    min-height: 100%;
    outline: none;
    padding: 1rem;
}

:deep(.ProseMirror p.is-editor-empty:first-child::before) {
    content: attr(data-placeholder);
    float: left;
    color: #adb5bd;
    pointer-events: none;
    height: 0;
}

@media (max-width: 767.98px) {
    .sermon-editor__form,
    .sermon-editor__layout {
        height: auto;
        overflow: visible;
    }

    .sermon-editor__column,
    .sermon-editor__sidebar,
    .editor-scroll-area {
        height: auto;
        overflow: visible;
    }

    .sermon-editor__card {
        height: auto;
    }
}
</style>
