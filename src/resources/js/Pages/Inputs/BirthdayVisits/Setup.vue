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
    <admin-layout title="Geburtstagsbesuche eintragen">
        <template #navbar-left>
            <NavButton
                type="primary"
                title="Eintragen"
                icon="mdi mdi-calendar"
                :disabled="!!(file && mySetup.calendar)"
                @click="execute"
            >
                Eintragen
            </NavButton>
        </template>
        <FormSelectize
            v-model="mySetup.calendar"
            label="In den folgenden Kalender eintragen"
            :options="calendarConnections"
            title-key="title"
            name="calendarConnections"
        />
        <FormInput
            v-model="mySetup.password"
            type="password"
            label="Technisches Passwort"
        />
        <div v-if="file">
            <i>Datei ausgewählt.</i>
            <NavButton
                type="danger"
                icon="mdi mdi-delete"
                force-icon
                @click="file = null"
            >
                Zurücksetzen
            </NavButton>
        </div>
        <div v-else>
            <FormFileUpload
                no-camera
                no-description
                no-pixabay
                no-url
                @input="upload"
            />
        </div>
        <hr />
        <FormGroup label="Besuchstermine nur an folgenden Tagen gestatten">
            <div>
                <FormCheck
                    v-model="mySetup.permitted[1]"
                    label="Montag"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[2]"
                    label="Dienstag"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[3]"
                    label="Mittwoch"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[4]"
                    label="Donnerstag"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[5]"
                    label="Freitag"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[6]"
                    label="Samstag"
                    class="form-check-inline"
                />
                <FormCheck
                    v-model="mySetup.permitted[7]"
                    label="Sonntag"
                    class="form-check-inline"
                />
            </div>
        </FormGroup>
        <FormCheck
            v-model="mySetup.forceNext"
            label="Besuche frühestens am Folgetag einplanen"
            class="form-check-inline"
        />
        <FormInput
            v-model="mySetup.duration"
            label="Geplante Besuchsdauer (Minuten)"
            type="number"
        />
        <FormGroup label="Beginn">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.earliest"
                        label="Frühestens"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.latest"
                        label="Spätestens"
                    />
                </div>
            </div>
        </FormGroup>
        <FormGroup label="Mittagspause">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.pauseFrom"
                        label="Von"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.pauseTo"
                        label="Bis"
                    />
                </div>
            </div>
        </FormGroup>
        <FormGroup label="Abstand zu anderen Terminen (Minuten)">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.preceding"
                        label="Vorher"
                        type="number"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        v-model="mySetup.trailing"
                        label="Hinterher"
                        type="number"
                    />
                </div>
            </div>
        </FormGroup>
    </admin-layout>
</template>

<script>
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import FormFileUpload from '../../../components/Ui/forms/FormFileUpload.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * Einstellungen für die Geburtstagsbesuche.
 *
 * @typedef {Object} BirthdaySetup
 * @property {number|string} [calendar] Kalender-ID.
 * @property {string} [password] Technisches Passwort.
 * @property {number|string} [duration] Geplante Besuchsdauer.
 * @property {string} [earliest] Frühester Beginn.
 * @property {string} [latest] Spätester Beginn.
 * @property {number|string} [preceding] Abstand zu vorherigen Terminen.
 * @property {string} [pauseFrom] Beginn der Mittagspause.
 * @property {string} [pauseTo] Ende der Mittagspause.
 * @property {number|string} [trailing] Abstand zu folgenden Terminen.
 * @property {Record<number, boolean>} [permitted] Erlaubte Wochentage.
 * @property {number|boolean} [forceNext] Besuche frühestens am Folgetag.
 */

/**
 * Kalenderverbindung in der Auswahlliste.
 *
 * @typedef {Object} CalendarConnection
 * @property {number|string} id Kennung der Kalenderverbindung.
 */

export default {
    name: 'Setup',
    components: {
        FormCheck,
        NavButton,
        FormSelectize,
        FormGroup,
        FormFileUpload,
        FormInput,
    },
    props: {
        calendarConnections: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        setup: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        /** @type {BirthdaySetup} */
        const setup = /** @type {BirthdaySetup} */ (/** @type {unknown} */ (this.setup))
        /** @type {CalendarConnection[]} */
        const calendarConnections = /** @type {CalendarConnection[]} */ (
            /** @type {unknown} */ (this.calendarConnections)
        )
        return {
            file: /** @type {File | null} */ (null),
            uploading: false,
            mySetup: {
                calendar: /** @type {CalendarConnection} */ (calendarConnections[0]).id,
                password: '',
                duration: setup.duration || 30,
                earliest: setup.earliest || '10:00',
                latest: setup.latest || '17:30',
                preceding: setup.preceding || 30,
                pauseFrom: setup.pauseFrom || '12:30',
                pauseTo: setup.pauseTo || '14:30',
                trailing: setup.trailing || 30,
                permitted: setup.permitted || {
                    1: false,
                    2: false,
                    3: false,
                    4: true,
                    5: true,
                    6: true,
                    7: true,
                },
                forceNext: setup.forceNext || 0,
            },
        }
    },
    methods: {
        /**
         * Übernimmt die ausgewählte Kalenderdatei.
         *
         * @param {File} file Ausgewählte Datei.
         * @returns {void}
         */
        upload(file) {
            this.file = file
        },
        /**
         * Sendet die Einstellungen zusammen mit der Datei an den Server.
         *
         * @returns {void}
         */
        execute() {
            const fd = new FormData()
            fd.append('setup[calendar]', String(this.mySetup.calendar))
            fd.append('setup[password]', this.mySetup.password)
            fd.append('setup[duration]', String(this.mySetup.duration))
            fd.append('setup[earliest]', this.mySetup.earliest)
            fd.append('setup[latest]', this.mySetup.latest)
            fd.append('setup[pauseFrom]', this.mySetup.pauseFrom)
            fd.append('setup[pauseTo]', this.mySetup.pauseTo)
            fd.append('setup[preceding]', String(this.mySetup.preceding))
            fd.append('setup[trailing]', String(this.mySetup.trailing))
            fd.append('setup[permitted]', JSON.stringify(this.mySetup.permitted))
            fd.append('setup[forceNext]', String(this.mySetup.forceNext))
            if (this.file) fd.append('attachment', this.file)

            this.uploading = true
            this.$inertia.post(route('inputs.save', { input: 'birthdayVisits' }), fd, {
                headers: {
                    'Content-Type': 'multipart/form-data',
                },
            })
        },
    },
}
</script>

<style scoped></style>
