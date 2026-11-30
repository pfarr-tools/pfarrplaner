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
    <admin-layout title="Psalm bearbeiten">
        <template #navbar-left>
            <SaveButton @click="savePsalm" />
            <NavButton
                class="ms-1"
                title="Kopie als neuen Psalm speichern"
                type="light"
                icon="mdi mdi-content-save-move-outline"
                @click="saveAsCopy"
            >
                Kopie speichern
            </NavButton>
        </template>
        <div class="row">
            <div class="col-md-8">
                <FormInput
                    v-model="myPsalm.title"
                    label="Titel des Psalms"
                />
                <FormTextarea
                    v-model="myPsalm.intro"
                    name="intro"
                    label="Einleitende Worte"
                />
                <FormTextarea
                    v-model="myPsalm.text"
                    name="text"
                    label="Text"
                />
                <FormTextarea
                    v-model="myPsalm.copyrights"
                    name="copyrights"
                    label="Copyrights"
                />
                <div class="row">
                    <div class="col-10">
                        <FormInput
                            v-model="myPsalm.songbook"
                            name="songbook"
                            label="Liederbuch"
                        />
                    </div>
                    <div class="col-2 form-group">
                        <FormInput
                            v-model="myPsalm.songbook_abbreviation"
                            name="songbook_abbreviation"
                            label="Abkürzung"
                        />
                    </div>
                </div>
                <FormInput
                    v-model="myPsalm.reference"
                    name="reference"
                    label="Liednummer"
                />
            </div>
            <div class="col-md-4">
                <div class="liturgical-text-quote">
                    <p v-if="myPsalm.title">
                        <b>{{ myPsalm.title }}</b>
                    </p>
                    <p v-if="myPsalm.intro">
                        <i>{{ myPsalm.intro }}</i>
                    </p>
                    <Nl2br
                        v-if="myPsalm.text"
                        tag="p"
                        :text="myPsalm.text ?? ''"
                    />
                </div>
                <TextStats :text="myPsalm.text ?? ''" />
            </div>
        </div>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import TextStats from '../../../components/LiturgyEditor/Elements/TextStats.vue'
import Nl2br from '../../../components/Ui/Nl2br.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

/**
 * Datensatz eines Psalms mit den vom Editor bearbeiteten Feldern.
 *
 * @typedef {Object} PsalmRecord
 * @property {number|string} id Kennung des Psalms.
 * @property {string|null} title Titel des Psalms.
 * @property {string|null} intro Einleitende Worte.
 * @property {string|null} text Text des Psalms.
 * @property {string|null} copyrights Copyright-Hinweise.
 * @property {string|null} songbook Name des Liederbuchs.
 * @property {string|null} songbook_abbreviation Abkürzung des Liederbuchs.
 * @property {string|null} reference Liednummer.
 */

export default {
    name: 'SongEditor',
    components: {
        NavButton,
        TextStats,
        Nl2br,
        FormTextarea,
        FormInput,
        SaveButton,
    },
    props: {
        psalm: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            myPsalm: /** @type {PsalmRecord} */ (/** @type {unknown} */ (this.psalm)),
            activeTab: 'home',
        }
    },
    methods: {
        /**
         * Speichert den bearbeiteten Psalm oder legt eine Kopie an.
         *
         * @returns {void}
         */
        savePsalm() {
            if (this.myPsalm.id) {
                this.$inertia.patch(
                    route('admin.psalm.update', [this.myPsalm.id]),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.myPsalm)
                    ),
                )
            } else {
                this.saveAsCopy()
            }
        },
        /**
         * Legt eine eigenständige Kopie des Psalms an.
         *
         * @returns {void}
         */
        saveAsCopy() {
            this.$inertia.post(
                route('admin.psalms.store'),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ ({
                        title: this.myPsalm.title,
                        copyrights: this.myPsalm.copyrights,
                        intro: this.myPsalm.intro,
                        songbook: this.myPsalm.songbook,
                        songbook_abbreviation: this.myPsalm.songbook_abbreviation,
                        reference: this.myPsalm.reference,
                        text: this.myPsalm.text,
                    })
                ),
            )
        },
    },
}
</script>

<style scoped>
.liturgical-text-quote {
    padding: 20px;
    border-left: solid 3px lightgray;
    margin: 10px;
}
</style>
