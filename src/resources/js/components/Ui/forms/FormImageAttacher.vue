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
    <div class="form-image-attacher">
        <FormGroup
            :label="label"
            :help="help"
            :is-checked-item="isCheckedItem"
        >
            <div v-if="uploading">
                Datei wird hochgeladen... <span class="mdi mdi-spin mdi-loading" />
            </div>
            <div v-else>
                <div v-if="myValue">
                    <img
                        class="img-fluid"
                        :src="route('image', { path: myValue.replace('attachments/', '') })"
                        alt="Vorschau des ausgewählten Bildes"
                    />
                    <div>
                        <a
                            class="btn btn-light btn-sm"
                            title="Bild herunterladen"
                            :href="
                                route('image', {
                                    path: myValue.replace('attachments/', ''),
                                    download: 1,
                                })
                            "
                        >
                            <span class="mdi mdi-download" /> Herunterladen
                        </a>
                        <button
                            class="btn btn-danger btn-sm"
                            title="Bild entfernen"
                            @click="detachImage"
                        >
                            <span class="mdi mdi-delete" /> Bild entfernen
                        </button>
                    </div>
                </div>
                <div v-else>
                    <FormFileUpload
                        :no-description="true"
                        :no-camera="noCamera"
                        :no-pixabay="noPixabay"
                        :no-url="noUrl"
                        :help-text="
                            handlePaste
                                ? 'Du kannst das Bild auch einfach mit Strg+V aus der Zwischenablage einfügen.'
                                : ''
                        "
                        @input="upload"
                        @upload-url="uploadUrl"
                    />
                </div>
            </div>
        </FormGroup>
        <Modal
            v-if="modalCropperOpen"
            title="Bild zuschneiden"
            min-height="50vh"
            max-height="80vh"
            :allow-cancel="allowNoCropping"
            close-button-label="Zuschneiden"
            cancel-button-label="Original verwenden"
            max-width="800"
            @close="cropImage"
            @cancel="modalCropperOpen = false"
        >
            <div style="height: 40vh; !important">
                <Cropper
                    ref="cropper"
                    class="cropper"
                    :src="cropableImage"
                    :canvas="canvasSettings"
                    :stencil-props="stencilSettings"
                />
            </div>
        </Modal>
    </div>
</template>

<script>
import FormFileUpload from './FormFileUpload.vue'
import FormGroup from './FormGroup.vue'
import Modal from '../modals/Modal.vue'
import { Cropper } from 'vue-advanced-cropper'
import 'vue-advanced-cropper/dist/style.css'

export default {
    name: 'FormImageAttacher',
    components: { FormGroup, Modal, FormFileUpload, Cropper },
    props: {
        attachRoute: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        detachRoute: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        modelValue: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        help: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        isCheckedItem: Boolean,
        handlePaste: Boolean,
        cropperCanvas: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        cropperStencil: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        width: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: null,
        },
        height: {
            /** @type {import('vue').PropType<number | null>} */
            type: Number,
            default: null,
        },
        noSource: Boolean,
        allowUncropped: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: null,
        },
        noCamera: Boolean,
        noUrl: Boolean,
        noPixabay: Boolean,
        noDescription: Boolean,
    },
    emits: ['input', 'update:modelValue'],
    data() {
        const canvasSettings = this.cropperCanvas || {}
        const stencilSettings = this.cropperStencil || {}
        if (this.width) {
            canvasSettings['width'] = this.width
        }
        if (this.height) {
            canvasSettings['height'] = this.height
        }
        if (this.width && this.height) {
            stencilSettings['aspectRatio'] = this.width / this.height
        }
        return {
            uploading: false,
            myValue: this.modelValue,
            modalCropperOpen: false,
            cropableImage: '',
            cropableAttachment: /** @type {Record<string, unknown>|null} */ (null),
            canvasSettings,
            stencilSettings,
            info: /** @type {{user?: string}|null} */ ({}),
            allowNoCropping:
                this.allowUncropped === undefined || this.allowUncropped === null
                    ? true
                    : this.allowUncropped,
        }
    },
    created() {
        if (this.handlePaste) window.addEventListener('paste', this.attachFromClipboard)
    },
    unmounted() {
        if (this.handlePaste) window.removeEventListener('paste', this.attachFromClipboard)
    },
    methods: {
        /**
         * Upload a pasted or selected image file.
         *
         * @param {File} file Image file to upload.
         * @returns {void}
         */
        upload(file) {
            const fd = new FormData()
            fd.append('attachments[0]', file)

            this.uploading = true
            window.axios
                .post(this.attachRoute ?? '', fd, {
                    headers: {
                        'Content-Type': 'multipart/form-data',
                    },
                })
                .then((response) => {
                    this.myValue = response.data.image
                    this.$emit('update:modelValue', response.data.image.toString())
                    this.uploading = false
                    this.allowCropping(response.data)
                })
        },
        /**
         * Attach an image downloaded from a URL.
         *
         * @param {{url: string, info?: {user?: string}, description?: string}} data Download information.
         * @returns {void}
         */
        uploadUrl(data) {
            this.uploading = true
            this.info = data.info || null
            window.axios
                .post(this.attachRoute ?? '', {
                    uploadFromUrl: data.url,
                    attachment_text: data.description,
                })
                .then((response) => {
                    this.myValue = response.data.image
                    this.$emit('input', response.data.image.toString())
                    this.$emit('update:modelValue', response.data.image.toString())
                    this.uploading = false
                    this.allowCropping(response.data)
                })
        },
        /**
         * Build the image URL for an attachment path.
         *
         * @param {string} image Stored attachment path.
         * @returns {string} Image route.
         */
        imageRoute(image) {
            return route('image', { path: image.replace('attachments/', '') })
        },
        /**
         * Open the cropper for a newly uploaded image.
         *
         * @param {{image: string}} data Upload response.
         * @returns {void}
         */
        allowCropping(data) {
            this.modalCropperOpen = true
            this.cropableImage = this.imageRoute(data.image)
            this.cropableAttachment = data
        },
        /**
         * Delete the currently attached image.
         *
         * @returns {void}
         */
        detachImage() {
            if (!confirm('Willst du dieses Bild wirklich löschen?')) return
            window.axios.delete(this.detachRoute ?? '').then(() => {
                this.myValue = ''
                this.$emit('update:modelValue', '')
            })
        },
        /**
         * Upload an image pasted from the clipboard.
         *
         * @param {ClipboardEvent} event Paste event.
         * @returns {void}
         */
        attachFromClipboard(event) {
            const items = event.clipboardData?.items
            if (!items) return
            let blob = null

            for (const item of items) {
                if (item.type.indexOf('image') === 0) {
                    blob = item.getAsFile()
                }
            }
            // upload image if there is a pasted image
            if (blob !== null) {
                this.upload(blob)
                event.preventDefault()
            }
        },
        /**
         * Crop the image and upload the rendered result.
         *
         * @returns {void}
         */
        cropImage() {
            const cropper = /** @type {{getResult: () => {canvas: HTMLCanvasElement|null}}} */ (
                this.$refs['cropper']
            )
            const { canvas } = cropper.getResult()
            if (canvas) {
                if (!this.noSource && this.info?.user) {
                    const context = canvas.getContext('2d')
                    if (!context) return
                    context.save()
                    context.translate(10, canvas.height - 10)
                    context.rotate((3 * Math.PI) / 2)
                    context.font = '10px sans-serif'
                    context.fillStyle = '#ffffff'
                    context.textAlign = 'left'
                    context.fillText('Bild: pixabay / ' + this.info.user, 0, 0)
                    context.restore()
                }
                this.modalCropperOpen = false
                this.detachImage()
                const form = new FormData()
                canvas.toBlob((blob) => {
                    if (!blob) return
                    form.append('attachments[0]', blob)
                    form.append('legalInfo', JSON.stringify(this.info))
                    window.axios.post(this.attachRoute ?? '', form).then((response) => {
                        this.myValue = response.data.image
                        this.$emit('input', response.data.image.toString())
                        this.$emit('update:modelValue', response.data.image.toString())
                        this.uploading = false
                        this.info = null
                    })
                }, 'image/jpeg')
            }
        },
    },
}
</script>

<style scoped></style>
