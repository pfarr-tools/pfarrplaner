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
    <modal
        title="Worddokument einfügen"
        close-button-label="Abbrechen"
        :allow-cancel="false"
        submit-button-type="secondary"
        @cancel="$emit('input', '')"
        @close="$emit('input', '')"
    >
        <form-file-upload
            @input="upload"
            no-url="1"
            no-pixabay="1"
            no-camera="1"
            no-description="1"
        />
    </modal>
</template>

<script>
import Modal from '../../../Ui/modals/Modal.vue'
import { romanize } from '@pfarr.tools/romanize'
import FormFileUpload from '../../../Ui/forms/FormFileUpload.vue'
import { typedApi } from '../../Types/ApiClient.js'

export default {
    name: 'InsertWordDocumentDialog',
    emits: ['input'],
    components: { FormFileUpload, Modal },
    data() {
        return {
            insertBibleReference: '',
            uploading: false,
        }
    },
    methods: {
        /**
         * Lädt ein Worddokument hoch und übernimmt den importierten Text.
         *
         * @param {File} file Hochgeladene Datei.
         * @returns {void}
         */
        upload(file) {
            let fd = new FormData()
            fd.append('import', file)

            this.uploading = true
            typedApi(this.$api)()
                .post(route('api.liturgy.text.import'), fd, {
                    headers: {
                        'Content-Type': 'multipart/form-data',
                    },
                })
                .then((response) => {
                    this.$emit('input', response.data)
                })
        },
    },
}
</script>

<style scoped></style>
