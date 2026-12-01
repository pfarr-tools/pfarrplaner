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
    <div>
        <FormGroup
            :key="tabUpdate"
            :name="name"
            :label="label"
            :help="help"
        >
            <ul
                v-if="!noSourceTabs"
                class="nav nav-pills mb-1"
            >
                <li class="nav-item">
                    <a
                        class="nav-link"
                        :class="{ active: showTab == 0 }"
                        @click="showTab = 0"
                        >Lokale Dateien</a
                    >
                </li>
                <li
                    v-if="!noUrl"
                    class="nav-item"
                >
                    <a
                        class="nav-link"
                        :class="{ active: showTab == 1 }"
                        @click="showTab = 1"
                        >Aus dem Internet</a
                    >
                </li>
                <li
                    v-if="!noCamera"
                    class="nav-item"
                >
                    <a
                        class="nav-link"
                        :class="{ active: showTab == 2 }"
                        @click="showTab = 2"
                        >Von der Kamera</a
                    >
                </li>
                <li
                    v-if="showInbox"
                    class="nav-item"
                >
                    <a
                        class="nav-link"
                        :class="{ active: showTab == 3 }"
                        @click="showTab = 3"
                        >Aus der Ablage</a
                    >
                </li>
                <li
                    v-if="!noPixabay && pixabayEnabled"
                    class="nav-item"
                >
                    <a
                        class="nav-link"
                        :class="{ active: showTab == 4 }"
                        @click="showTab = 4"
                        >Von Pixabay</a
                    >
                </li>
            </ul>
            <div
                v-if="showTab == 0"
                class="upload-container"
            >
                <div
                    :key="String(dragging)"
                    class="drop-target"
                    :class="{ dragging: dragging }"
                    @dragenter.prevent="dragEnter"
                    @dragover.prevent
                    @dragleave.prevent="dragLeave"
                    @drop.prevent="drop"
                >
                    <input
                        ref="fileInput"
                        class="form-control-file"
                        type="file"
                        :name="name ?? undefined"
                        :multiple="multi"
                        @change="handleInput"
                        @dragenter="dragEnter"
                        @dragleave="dragLeave"
                        @drop="drop"
                    />
                    Hier klicken oder {{ multi ? 'Dateien' : 'Datei' }} hierher ziehen...
                    {{ helpText || '' }}
                </div>
            </div>
            <div v-if="showTab == 1">
                <FormInput
                    v-model="uploadUrl"
                    label="Url der Datei"
                />
                <NavButton
                    icon="mdi-upload"
                    :disabled="!uploadUrl"
                    @click="uploadFromUrl"
                >
                    Von URL laden
                </NavButton>
            </div>
            <div
                v-if="showTab == 2"
                class="upload-container"
            >
                <div
                    :key="String(dragging)"
                    class="drop-target"
                    :class="{ dragging: dragging }"
                >
                    <input
                        class="form-control-file"
                        accept="image/*"
                        capture="environment"
                        type="file"
                        @change="handleInput"
                    />
                    Hier klicken, um ein Bild mit der Kamera aufzunehmen
                </div>
            </div>
            <div v-if="showTab == 3">
                <div
                    v-for="inboxFile in inboxFiles"
                    :key="inboxFile.name"
                    class="row inbox-row"
                    @click="uploadFromInbox(inboxFile)"
                >
                    <div class="col-md-8">
                        <b><span :class="inboxFile.icon" /> {{ inboxFile.name }}</b>
                    </div>
                    <div class="col-md-2 text-muted">
                        {{ moment(inboxFile.date).format('DD.MM.YYYY HH:mm') }}
                    </div>
                    <div
                        class="col-md-2 text-right text-muted"
                        style="text-align: right"
                    >
                        {{ fileSize(inboxFile.filesize) }}
                    </div>
                </div>
                <hr />
                <NavButton
                    icon="mdi-refresh"
                    @click="refreshInboxIndex"
                >
                    Ablage neu einlesen
                </NavButton>
            </div>
            <div v-if="showTab == 4">
                <FormPixabayPicker @input="uploadFromPixabay" />
            </div>
        </FormGroup>
    </div>
</template>

<script>
import FormGroup from './FormGroup.vue'
import NavButton from '../buttons/NavButton.vue'
import FormInput from './FormInput.vue'
import FormPixabayPicker from './FormPixabayPicker.vue'
import { resolveApiClient } from '../apiClient.js'

export default {
    name: 'FormFileUpload',
    components: { FormPixabayPicker, FormInput, NavButton, FormGroup },
    props: {
        name: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        label: {
            type: String,
            default: '',
        },
        help: {
            type: String,
            default: '',
        },
        multiple: {
            type: Boolean,
            default: false,
        },
        helpText: {
            type: String,
            default: '',
        },
        noCamera: {
            type: Boolean,
            default: false,
        },
        noUrl: {
            type: Boolean,
            default: false,
        },
        noPixabay: {
            type: Boolean,
            default: false,
        },
        noDescription: {
            type: Boolean,
            default: false,
        },
        noInbox: {
            type: Boolean,
            default: false,
        },
        noSourceTabs: {
            type: Boolean,
            default: false,
        },
        cut: {
            type: String,
            default: '',
        },
    },
    emits: ['input', 'upload-url', 'upload-inbox'],
    data() {
        return {
            dragging: false,
            multi: this.multiple ? true : false,
            showTab: 0,
            uploadUrl: '',
            info: /** @type {unknown} */ (null),
            inboxFiles: [],
            showInbox: !this.noInbox,
            tabUpdate: 0,
            pixabayEnabled: this.$page?.props?.pixabayEnabled !== false,
        }
    },
    mounted() {
        this.refreshInboxIndex()
    },
    methods: {
        /**
         * Emit files selected with the native file input.
         *
         * @param {Event} event Change event of the file input.
         * @returns {void}
         */
        handleInput(event) {
            const input = /** @type {HTMLInputElement} */ (event.target)
            this.emitFiles(input.files || [])
            input.value = ''
            this.dragging = false
        },
        /**
         * Emit selected files once and keep the native input reusable.
         *
         * @param {FileList|File[]} files Selected files.
         * @returns {void}
         */
        emitFiles(files) {
            const selectedFiles = Array.from(files || [])
            if (!this.multi) selectedFiles.splice(1)
            selectedFiles.forEach((file) => this.$emit('input', file))
        },
        /**
         * Mark the drop target as active.
         *
         * @param {DragEvent} _e Drag event.
         * @returns {void}
         */
        dragEnter(_e) {
            this.dragging = true
        },
        /**
         * Remove the active marker from the drop target.
         *
         * @param {DragEvent} _e Drag event.
         * @returns {void}
         */
        dragLeave(_e) {
            this.dragging = false
        },
        /**
         * Handle dropped files or a dropped URL.
         *
         * @param {DragEvent} e Drop event.
         * @returns {Promise<void>}
         */
        async drop(e) {
            this.dragging = false

            // 1) Dropped file(s)
            const files = e.dataTransfer?.files
            if (files && files.length) {
                this.emitFiles(files)
                return
            }

            // 2) Dropped URL (e.g. dragging a picture or link)
            const uri =
                e.dataTransfer?.getData('text/uri-list') || e.dataTransfer?.getData('text/plain')
            if (uri && /^https?:\/\//i.test(uri.trim())) {
                this.uploadUrl = uri.trim()
                this.uploadFromUrl()
                return
            }
        },
        /**
         * Get human-readable file size
         * @param {number} size File size in bytes.
         * @returns {string}
         * @see https://programanddesign.com/js/human-readable-file-size-in-javascript/
         */
        fileSize(size) {
            const i = Math.floor(Math.log(size) / Math.log(1024))
            return (
                parseFloat((size / Math.pow(1024, i)).toFixed(2)) +
                ' ' +
                ['B', 'kB', 'MB', 'GB', 'TB'][i]
            )
        },
        refreshInboxIndex() {
            resolveApiClient(this.$api)
                .get(route('api.inbox.index'))
                .then((response) => {
                    if (!response.data) {
                        this.showInbox = false
                    } else {
                        this.inboxFiles = response.data
                        this.showInbox = true
                        this.tabUpdate++
                        this.$forceUpdate()
                    }
                })
        },
        uploadFromUrl() {
            this.$emit('upload-url', { url: this.uploadUrl, info: this.info })
        },
        /**
         * Prepare a Pixabay result for upload.
         *
         * @param {{webformatURL?: string, largeImageURL?: string, fullHDURL?: string, previewURL?: string}} e Pixabay result.
         * @returns {void}
         */
        uploadFromPixabay(e) {
            const imageUrls = [e.webformatURL, e.largeImageURL, e.fullHDURL, e.previewURL].filter(
                Boolean,
            )
            const cdnUrl = imageUrls.find((url) => {
                try {
                    return new URL(url || '').hostname === 'cdn.pixabay.com'
                } catch {
                    return false
                }
            })
            const sourceUrl = this.preferredPixabayUrl(cdnUrl || e.previewURL || imageUrls[0] || '')
            if (!sourceUrl) return
            this.uploadUrl = sourceUrl
            this.info = e
            this.$emit('upload-url', { url: this.uploadUrl, info: this.info, pixabay: true })
        },
        /**
         * Prefer the high-resolution CDN variant while avoiding Pixabay's rate-limited URLs.
         *
         * @param {string} url Candidate image URL.
         * @returns {string} Preferred image URL.
         */
        preferredPixabayUrl(url) {
            return url.replace(/_(?:150|640)\.(?=[a-z0-9]+(?:\?|$))/i, '_1280.')
        },
        /**
         * Emit a file selected from the server-side inbox.
         *
         * @param {{name: string}} e Inbox file.
         * @returns {void}
         */
        uploadFromInbox(e) {
            this.$emit('upload-inbox', e)
        },
    },
}
</script>

<style scoped lang="scss">
@use '../../../../sass/theme' as theme;

.upload-container {
    display: inline-block;
    position: relative;
    height: 6em;
    width: 100%;
}

.drop-target {
    position: absolute;
    top: 0;
    bottom: 0;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 0;
    font-weight: bold;
    color: darkgray;

    min-height: 6rem;
    vertical-align: center;
    text-align: center;
    border: solid 1px rgb(206, 212, 218);
    background-color: #e9ecef;
}

.drop-target.dragging {
    background-color: #fff;
    border-color: #80bdff;
    outline: 0;
    box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
}

.form-control-file {
    position: absolute;
    left: 0;
    opacity: 0;
    top: 0;
    bottom: 0;
    width: 100%;
}

.nav-pills {
    font-size: 1rem;
}

.nav-pills .nav-link {
    padding: 0.5rem 0.75rem;
    cursor: pointer;
}

.inbox-row:nth-child(odd) {
    background-color: #f2f2f2;
}

.inbox-row:hover {
    background-color: theme.theme-color('primary') !important;
    color: white;
    cursor: pointer !important;
}

.inbox-row:hover .text-muted {
    color: white !important;
}
</style>
