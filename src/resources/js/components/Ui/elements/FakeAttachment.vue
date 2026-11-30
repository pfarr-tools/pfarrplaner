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
        class="attachment btn btn-light"
        :title="title + ' herunterladen'"
        @click="download"
    >
        <b
            ><span
                class="fa"
                :class="icon"
            />
            {{ title }}</b
        ><br />
        <small v-if="description">{{ description }}<br /></small>
        <small>.{{ extension }}{{ size ? ', ' + size : '' }}</small>
        <span class="float-right mdi mdi-download" />
    </div>
</template>

<script>
export default {
    name: 'FakeAttachment',
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        icon: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        extension: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        size: {
            /** @type { import('vue').PropType<string | number | null> } */
            type: [String, Number],
            default: null,
        },
        href: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        description: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        useInertia: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },
    emits: ['download', 'delete-attachment'],
    methods: {
        /**
         * Open a generated attachment or notify the parent.
         *
         * @param {MouseEvent} e Click event on the attachment.
         * @returns {void}
         */
        download(e) {
            if (this.href) {
                e.preventDefault()
                if (this.useInertia) {
                    this.$inertia.get(this.href)
                } else {
                    window.location.href = this.href
                }
            } else {
                this.$emit('download')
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
        /**
         * Ask the parent to delete this attachment.
         *
         * @param {Event} _event Click event on the delete button.
         * @returns {void}
         */
        deleteAttachment(_event) {
            this.$emit('delete-attachment')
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
small {
    padding-left: 15px;
}
.btn-danger {
    margin-top: -0.3rem;
}
.mdi-download {
    color: gray;
}
</style>
