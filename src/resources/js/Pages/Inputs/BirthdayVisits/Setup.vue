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
                @click="execute"
                :disabled="!!(file && mySetup.calendar)"
                >Eintragen
            </NavButton>
        </template>
        <FormSelectize
            label="In den folgenden Kalender eintragen"
            :options="calendarConnections"
            title-key="title"
            v-model="mySetup.calendar"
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
                >Zurücksetzen</NavButton
            >
        </div>
        <div v-else>
            <FormFileUpload
                @input="upload"
                no-camera="1"
                no-description="1"
                no-pixabay="1"
                no-url="1"
            />
        </div>
        <hr />
        <FormGroup label="Besuchstermine nur an folgenden Tagen gestatten">
            <div>
                <FormCheck
                    label="Montag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[1]"
                />
                <FormCheck
                    label="Dienstag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[2]"
                />
                <FormCheck
                    label="Mittwoch"
                    class="form-check-inline"
                    v-model="mySetup.permitted[3]"
                />
                <FormCheck
                    label="Donnerstag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[4]"
                />
                <FormCheck
                    label="Freitag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[5]"
                />
                <FormCheck
                    label="Samstag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[6]"
                />
                <FormCheck
                    label="Sonntag"
                    class="form-check-inline"
                    v-model="mySetup.permitted[7]"
                />
            </div>
        </FormGroup>
        <FormCheck
            label="Besuche frühestens am Folgetag einplanen"
            class="form-check-inline"
            v-model="mySetup.forceNext"
        />
        <FormInput
            label="Geplante Besuchsdauer (Minuten)"
            v-model="mySetup.duration"
            type="number"
        />
        <FormGroup label="Beginn">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        label="Frühestens"
                        v-model="mySetup.earliest"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        label="Spätestens"
                        v-model="mySetup.latest"
                    />
                </div>
            </div>
        </FormGroup>
        <FormGroup label="Mittagspause">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        label="Von"
                        v-model="mySetup.pauseFrom"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        label="Bis"
                        v-model="mySetup.pauseTo"
                    />
                </div>
            </div>
        </FormGroup>
        <FormGroup label="Abstand zu anderen Terminen (Minuten)">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        label="Vorher"
                        v-model="mySetup.preceding"
                        type="number"
                    />
                </div>
                <div class="col-md-6">
                    <FormInput
                        label="Hinterher"
                        v-model="mySetup.trailing"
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
    props: ['calendarConnections', 'setup'],
    data() {
        return {
            file: /** @type {File | null} */ (null),
            uploading: false,
            mySetup: {
                calendar: this.calendarConnections[0].id,
                password: '',
                duration: this.setup.duration || 30,
                earliest: this.setup.earliest || '10:00',
                latest: this.setup.latest || '17:30',
                preceding: this.setup.preceding || 30,
                pauseFrom: this.setup.pauseFrom || '12:30',
                pauseTo: this.setup.pauseTo || '14:30',
                trailing: this.setup.trailing || 30,
                permitted: this.setup.permitted || {
                    1: false,
                    2: false,
                    3: false,
                    4: true,
                    5: true,
                    6: true,
                    7: true,
                },
                forceNext: this.setup.forceNext || 0,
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
            fd.append('setup[calendar]', this.mySetup.calendar)
            fd.append('setup[password]', this.mySetup.password)
            fd.append('setup[duration]', this.mySetup.duration)
            fd.append('setup[earliest]', this.mySetup.earliest)
            fd.append('setup[latest]', this.mySetup.latest)
            fd.append('setup[pauseFrom]', this.mySetup.pauseFrom)
            fd.append('setup[pauseTo]', this.mySetup.pauseTo)
            fd.append('setup[preceding]', this.mySetup.preceding)
            fd.append('setup[trailing]', this.mySetup.trailing)
            fd.append('setup[permitted]', JSON.stringify(this.mySetup.permitted))
            fd.append('setup[forceNext]', this.mySetup.forceNext)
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
