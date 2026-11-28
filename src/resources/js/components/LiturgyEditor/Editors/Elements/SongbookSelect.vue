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
    <div class="songbook-select">
        <div :key="songbooks.length">
            <form-selectize
                :options="songbooks"
                v-model="myValue"
                :settings="settings"
                @update:modelValue="handleSelect"
            />
        </div>
        <modal
            title="Neues Liederbuch anlegen"
            v-if="showModal"
            @close="closeModal"
            @cancel="cancelModal"
            @shown="modalShown"
            close-button-label="Speichern"
        >
            <form-input
                label="Titel"
                v-model="modalSongbook.name"
            />
            <form-input
                label="Kürzel"
                v-model="modalSongbook.code"
            />
            <form-input
                label="ISBN"
                v-model="modalSongbook.isbn"
            />
            <form-textarea
                label="Beschreibung"
                v-model="modalSongbook.description"
            />
        </modal>
    </div>
</template>

<script>
import FormSelectize from '../../../Ui/forms/FormSelectize.vue'
import Modal from '../../../Ui/modals/Modal.vue'
import FormInput from '../../../Ui/forms/FormInput.vue'
import FormTextarea from '../../../Ui/forms/FormTextarea.vue'

export default {
    name: 'SongbookSelect',
    emits: ['update:modelValue'],
    components: { FormTextarea, FormInput, Modal, FormSelectize },
    props: ['modelValue', 'songbooks', 'pivot'],
    data() {
        return {
            myValue: this.modelValue ? this.modelValue.id || this.modelValue : null,
            settings: {
                searchField: ['name', 'code'],
                create: this.addSongbook,
                render: {
                    option_create: function (data, escape) {
                        return (
                            '<div class="create">Neues Liederbuch anlegen: <strong>' +
                            escape(data.input) +
                            '</strong>&hellip;</div>'
                        )
                    },
                    item: function (item, escape) {
                        return '<div>' + escape(item.name) + ' (' + escape(item.code) + ')</div>'
                    },
                    option: function (item, escape) {
                        return '<div>' + escape(item.name) + ' (' + escape(item.code) + ')</div>'
                    },
                },
            },
            createCallback: null,
            modalSongbook: {},
            showModal: false,
        }
    },
    watch: {
        modelValue(val) {
            this.myValue = val ? val.id || val : null
        },
    },
    methods: {
        addSongbook(item, callback = null) {
            this.createCallback = callback
            this.modalSongbook = {
                name: item,
                code: '',
                isbn: '',
                description: '',
                image: '',
            }
            this.showModal = true
        },
        closeModal() {
            this.createCallback({})
            this.$api()
                .post(route('api.songbooks.store'), this.modalSongbook)
                .then((response) => {
                    this.modalSongbook = response.data
                    this.songbooks.push(this.modalSongbook)
                    this.myValue = this.modalSongbook.id
                    this.$forceUpdate()
                    this.handleSelect(this.myValue)
                })
            this.showModal = false
        },
        cancelModal() {
            this.showModal = false
        },
        handleSelect(value = this.myValue) {
            this.myValue = value
            let filtered = this.songbooks.filter((item) => {
                return item.id == value
            })
            if (filtered.length) {
                filtered = filtered[0]
                filtered.pivot = this.pivot
                filtered.pivot.songbook_id = value
                this.$emit('update:modelValue', filtered)
            }
        },
    },
}
</script>

<style scoped></style>
