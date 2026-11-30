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
    <div
        class="attachment-list"
        :class="{ dragging: dragging }"
        @dragenter.prevent="dragEnter"
        @dragover.prevent
        @dragleave.prevent="dragLeave"
        @drop.prevent="handleDrop"
    >
        <FormFileUploader
            v-if="uploadRoute"
            ref="uploader"
            :upload-route="uploadRoute"
            :chunk-upload-route="chunkUploadRoute || ''"
            :chunk-target="chunkTarget"
            :presets="presets"
            @drop.stop
            @queue-change="pendingUploads = $event"
            @update:model-value="updateAttachments"
        />
        <div
            v-if="autoAttachments.length || attachments.length"
            class="attachment-items"
        >
            <div
                v-for="attachment in autoAttachments"
                :key="'auto-' + attachment.key"
                class="attachment auto-attachment"
            >
                <div
                    class="attachment-content"
                    @click.prevent="$emit('open-auto-attachment', attachment)"
                >
                    <b
                        ><span
                            class="fa"
                            :class="attachment.icon"
                        />
                        {{ attachment.title }}</b
                    ><br />
                    <small>.{{ attachment.extension }}, {{ attachment.size }}</small>
                </div>
                <div class="attachment-actions">
                    <button
                        type="button"
                        class="btn btn-sm btn-outline-secondary"
                        title="Datei öffnen"
                        @click.prevent="$emit('open-auto-attachment', attachment)"
                    >
                        <span class="mdi mdi-download" />
                    </button>
                </div>
            </div>
            <Attachment
                v-for="(attachment, attachmentIndex) in attachments"
                :key="attachment.id || attachment.file || attachmentIndex"
                :attachment="attachment"
                :inline-lightbox="false"
                allow-delete
                @delete-attachment="deleteAttachment(attachment)"
                @show-lightbox="openLightbox(attachment)"
            />
        </div>
        <div
            v-if="!(attachments.length || pendingUploads || preventEmptyListMessage)"
            class="alert alert-info"
        >
            {{ emptyMessage || 'Es sind noch keine Dateianhänge vorhanden.' }}
        </div>
        <AttachmentLightbox
            v-if="lightboxIndex !== null"
            :attachments="imageAttachments"
            :index="lightboxIndex"
            @close="lightboxIndex = null"
            @previous="previousImage"
            @next="nextImage"
        />
    </div>
</template>

<script>
/** @typedef {import('./attachmentTypes').AttachmentRecord} AttachmentRecord */
/** @typedef {import('./attachmentTypes').AutoAttachmentRecord} AutoAttachmentRecord */

const axios = window.axios
import Attachment from './Attachment.vue'
import AttachmentLightbox from './AttachmentLightbox.vue'
import FormFileUploader from '../forms/FormFileUploader.vue'

export default {
    name: 'AttachmentList',
    components: { Attachment, AttachmentLightbox, FormFileUploader },
    props: {
        modelValue: {
            /** @type {import('vue').PropType<AttachmentRecord[]>} */
            type: Array,
            /** Ohne übergebene Anhänge ist die Liste anfangs leer. */
            default: () => [],
        },
        deleteRouteName: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        emptyMessage: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        parentType: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        parentRouteKey: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: 'id',
        },
        parentObject: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        preventEmptyListMessage: Boolean,
        uploadRoute: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        chunkUploadRoute: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        chunkTarget: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        presets: {
            type: Array,
            /** Ohne Vorgaben werden keine zusätzlichen Anhänge angeboten. */
            default: () => [],
        },
        autoAttachments: {
            /** @type {import('vue').PropType<AutoAttachmentRecord[]>} */
            type: Array,
            /** Ohne automatische Anhänge bleibt die Liste leer. */
            default: () => [],
        },
    },
    emits: ['update:modelValue', 'open-auto-attachment', 'drop-files'],
    data() {
        return {
            attachments: /** @type {AttachmentRecord[]} */ (this.modelValue || []),
            dragging: false,
            lightboxIndex: /** @type {number|null} */ (null),
            pendingUploads: 0,
        }
    },
    computed: {
        imageAttachments() {
            return this.attachments.filter(
                (attachment) => attachment.hasFile && attachment.mimeType?.startsWith('image/'),
            )
        },
    },
    watch: {
        modelValue: {
            /**
             * Keep the local attachment list in sync with the model value.
             *
             * @param {AttachmentRecord[]} value Updated attachment list.
             * @returns {void}
             */
            handler(value) {
                this.attachments = value || []
            },
            deep: true,
        },
    },
    methods: {
        /**
         * Delete an attachment after user confirmation.
         *
         * @param {AttachmentRecord} attachment Attachment to delete.
         * @returns {void}
         */
        deleteAttachment(attachment) {
            if (!this.deleteRouteName || !this.parentType) return
            if (!confirm('Willst du diese Datei wirklich löschen?')) return
            const config = /** @type {Record<string, unknown>} */ ({ attachment: attachment.id })
            const parent = /** @type {Record<string, unknown>} */ (this.parentObject || {})
            config[this.parentType] = parent[this.parentRouteKey || 'id']
            axios.delete(route(this.deleteRouteName, config)).then((response) => {
                this.attachments = /** @type {AttachmentRecord[]} */ (response.data)
                this.$emit('update:modelValue', this.attachments)
            })
        },
        /**
         * Merge uploaded attachments into the current list.
         *
         * @param {AttachmentRecord[]|null} attachments Newly uploaded attachments.
         * @returns {void}
         */
        updateAttachments(attachments) {
            const incoming = /** @type {AttachmentRecord[]} */ (attachments || [])
            const byId = new Map(this.attachments.map((attachment) => [attachment.id, attachment]))
            incoming.forEach((attachment) => byId.set(attachment.id, attachment))
            this.attachments = [...byId.values()]
            this.$emit('update:modelValue', this.attachments)
        },
        dragEnter() {
            this.dragging = true
        },
        dragLeave() {
            this.dragging = false
        },
        /**
         * Forward dropped files to the uploader component.
         *
         * @param {DragEvent} event Drop event of the list surface.
         * @returns {void}
         */
        handleDrop(event) {
            this.dragging = false
            const files = Array.from(event.dataTransfer?.files || [])
            const uploader = /** @type {{addFile?: (files: File[]) => void}|undefined} */ (
                this.$refs['uploader']
            )
            if (files.length && uploader?.addFile) uploader.addFile(files)
            else if (files.length) this.$emit('drop-files', files)
        },
        /**
         * Open the lightbox at the selected image.
         *
         * @param {AttachmentRecord} attachment Image to display.
         * @returns {void}
         */
        openLightbox(attachment) {
            this.lightboxIndex = this.imageAttachments.findIndex(
                (item) => item.id === attachment.id,
            )
        },
        previousImage() {
            if (this.lightboxIndex === null) return
            this.lightboxIndex =
                (this.lightboxIndex - 1 + this.imageAttachments.length) %
                this.imageAttachments.length
        },
        nextImage() {
            if (this.lightboxIndex === null) return
            this.lightboxIndex = (this.lightboxIndex + 1) % this.imageAttachments.length
        },
    },
}
</script>

<style scoped>
.attachment-list.dragging {
    outline: 2px dashed #0d6efd;
    outline-offset: 0.35rem;
    background: rgba(13, 110, 253, 0.04);
}

.attachment-items {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 0.75rem;
    margin-top: 1rem;
}

.auto-attachment {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.5rem;
    width: 100%;
    margin-bottom: 0.25rem;
    padding: 0.75rem;
    text-align: left;
    vertical-align: middle;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background: var(--bs-body-bg);
    box-shadow: var(--bs-box-shadow-sm);
    cursor: pointer;
}

.auto-attachment .attachment-content {
    min-width: 0;
}
.auto-attachment .attachment-actions {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
}

@media (max-width: 575.98px) {
    .attachment-items {
        grid-template-columns: 1fr;
    }
}
</style>
