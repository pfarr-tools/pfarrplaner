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
        class="attachment"
        :title="tooltipTitle"
        @click.prevent="download"
    >
        <div class="attachment-content">
            <b
                ><span
                    class="fa"
                    :class="attachment.icon"
                />
                {{ attachment.title }}</b
            ><br />
            <small
                v-if="attachment.errorMessage"
                class="text-danger"
                >{{ attachment.errorMessage }}</small
            >
            <small v-else
                >.{{ attachment.extension
                }}<span v-if="attachment.size !== null"
                    >, {{ fileSize(Number(attachment.size)) }}</span
                ></small
            >
        </div>
        <div class="attachment-actions">
            <button
                v-if="allowDelete"
                type="button"
                class="btn btn-sm btn-outline-danger"
                title="Anhang löschen"
                @click.prevent.stop="deleteAttachment($event)"
            >
                <span class="mdi mdi-delete" />
            </button>
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary"
                title="Datei herunterladen"
                :disabled="!attachment.hasFile"
                @click.prevent.stop="download"
            >
                <span
                    class="mdi"
                    :class="downloadIconClass"
                />
            </button>
        </div>
        <img
            v-if="isImage"
            class="preview"
            :src="imageRoute()"
            :alt="'Vorschau von ' + attachment.title"
            @click.stop="openLightbox"
        />
        <div
            v-if="isImage && showLightBox && inlineLightbox"
            class="lightbox-backdrop"
            @click.stop="showLightBox = false"
            @keydown.esc="showLightBox = false"
        >
            <div
                class="btn btn-dark lightbox-close"
                title="Vorschau schließen"
            >
                <span class="mdi mdi-close" />
            </div>
            <div
                class="lightbox"
                @keydown.esc="showLightBox = false"
            >
                <img
                    class="img-fluid"
                    :src="imageRoute()"
                    :alt="'Vorschau von ' + attachment.title"
                    @keydown.esc="showLightBox = false"
                />
                <div
                    class="mt-2"
                    @keydown.esc="showLightBox = false"
                >
                    <button
                        class="btn btn-primary"
                        @click.stop="download"
                        @keydown.esc="showLightBox = false"
                    >
                        Download
                    </button>
                    <a
                        class="btn btn-secondary"
                        target="_blank"
                        :href="imageRoute()"
                        >In neuem Tab öffnen</a
                    >
                </div>
            </div>
        </div>
    </div>
</template>

<script>
/** @typedef {import('./attachmentTypes').AttachmentRecord} AttachmentRecord */

export default {
    name: 'Attachment',
    props: {
        attachment: {
            /** @type {import('vue').PropType<AttachmentRecord>} */
            type: Object,
            required: true,
        },
        allowDelete: Boolean,
        inlineLightbox: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: true,
        },
    },
    emits: ['delete-attachment', 'show-lightbox'],
    data() {
        return {
            showLightBox: false,
        }
    },
    computed: {
        isImage() {
            return (
                Boolean(this.attachment.hasFile) &&
                this.attachment.mimeType?.substr(0, 5) === 'image'
            )
        },
        tooltipTitle() {
            return this.attachment.errorMessage
                ? this.attachment.errorMessage
                : this.attachment.title + ' herunterladen'
        },
        downloadIconClass() {
            return this.attachment.hasFile ? 'mdi-download' : 'mdi-alert-circle text-danger'
        },
    },
    methods: {
        download() {
            if (!this.attachment.hasFile) return
            this.redirectTo(route('attachment', { attachment: this.attachment.id }))
        },
        /**
         * Navigate to a download URL.
         *
         * @param {string} url Download URL.
         * @returns {void}
         */
        redirectTo(url) {
            window.location.href = url
        },
        /**
         * Get human-readable file size
         * @param {number} size File size in bytes.
         * @returns {string}
         * @see https://programanddesign.com/js/human-readable-file-size-in-javascript/
         */
        fileSize(size) {
            if (!size) return '0 B'
            const i = Math.floor(Math.log(size) / Math.log(1024))
            return (
                parseFloat((size / Math.pow(1024, i)).toFixed(2)) +
                ' ' +
                ['B', 'kB', 'MB', 'GB', 'TB'][i]
            )
        },
        /**
         * Ask the parent to delete this attachment.
         *
         * @param {Event} _event Click event on the delete button.
         * @returns {void}
         */
        deleteAttachment(_event) {
            this.$emit('delete-attachment')
        },
        imageRoute() {
            return route('image', {
                path: this.attachment.file?.replace('attachments/', '') || '',
            })
        },
        openLightbox() {
            this.$emit('show-lightbox', this.attachment)
            if (this.inlineLightbox) this.showLightBox = true
        },
    },
}
</script>

<style scoped>
.attachment {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    gap: 0.5rem;
    width: 100%;
    text-align: left;
    margin-bottom: 0.25rem;
    padding: 0.75rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius);
    background: var(--bs-body-bg);
    box-shadow: var(--bs-box-shadow-sm);
    cursor: pointer;
}

.attachment-content {
    min-width: 0;
}
.attachment-actions {
    display: flex;
    align-items: flex-start;
    gap: 0.5rem;
}
small {
    color: var(--bs-secondary-color);
}

.preview {
    grid-column: 1 / -1;
    width: 100%;
    height: 7rem;
    margin-top: 0.25rem;
    padding: 0.25rem;
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-sm);
    object-fit: contain;
    background: var(--bs-light-bg-subtle);
    display: block;
}

.lightbox {
    margin: 0;
    position: absolute;
    width: 90%;
    top: 50%;
    left: 50%;
    -ms-transform: translate(-50%, -50%);
    transform: translate(-50%, -50%);
}

.lightbox img {
    max-height: 80vh;
}

.lightbox-close {
    position: absolute;
    top: 1em;
    right: 1em;
}

.lightbox-backdrop {
    position: fixed;
    padding: 0;
    margin: 0;

    top: 0;
    left: 0;

    width: 100%;
    height: 100%;
    background: rgba(0, 0, 0, 0.7);
    z-index: 20000;

    vertical-align: center;
    text-align: center;
}
</style>
