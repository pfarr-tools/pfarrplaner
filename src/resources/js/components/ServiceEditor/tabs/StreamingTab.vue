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
    <div class="streaming-tab">
        <div
            v-if="!myService.youtube_url && !creatingStream"
            class="alert alert-info"
        >
            Diesem Gottesdienst ist noch kein Livestream zugeordnet.
            <div
                v-if="myService.city.google_access_token"
                class="form-class"
            >
                <button
                    class="btn btn-light"
                    @click.prevent="createLivestream"
                >
                    <span class="mdi mdi-youtube" /> Jetzt auf YouTube anlegen
                </button>
            </div>
            <hr />
            <FormInput
                v-model="myService.youtube_url"
                label="YouTube-Adresse"
                help="Möglichkeit zur manuellen Eingabe eines YouTube-Links"
                name="youtube_url"
            />
        </div>
        <div v-if="creatingStream">
            <div class="alert alert-info">
                <span class="mdi mdi-spin mdi-loading" /> Ein Livestream wird angelegt. Bitte
                warten...
            </div>
        </div>
        <div v-if="myService.youtube_url">
            <div class="row">
                <div class="col-md-6">
                    <FormInput
                        v-model="myService.youtube_url"
                        name="youtube_url"
                        label="YouTube-URL"
                    />
                    <div v-if="myService.city.google_access_token">
                        <FormInput
                            v-model="myService.cc_streaming_url"
                            name="cc_streaming_url"
                            label="URL zu einem parallel gestreamten Kindergottesdienst"
                        />
                        <FormInput
                            v-model="myService.offering_url"
                            name="offering_url"
                            label="URL zu einer Seite für Onlinespenden"
                        />
                        <FormInput
                            v-model="myService.meeting_url"
                            name="meeting_url"
                            label="URL zu einer Seite für ein 'virtuelles Kirchencafé'"
                        />
                    </div>
                </div>
                <div class="col-md-6">
                    <div
                        v-if="service.youtube_url"
                        class="form-group"
                    >
                        <iframe
                            width="560"
                            height="315"
                            :src="embedUrl"
                            title="YouTube-Vorschau"
                            frameborder="0"
                            allow="
                                accelerometer;
                                autoplay;
                                clipboard-write;
                                encrypted-media;
                                gyroscope;
                                picture-in-picture;
                            "
                            allowfullscreen
                        /><br />
                        <FormGroup>
                            <a
                                class="btn btn-light"
                                :href="myService.youtube_url"
                                title="Öffnet das YouTube-Video in einem neuen Fenster"
                                target="_blank"
                                rel="noopener noreferrer"
                                ><span class="mdi mdi-youtube" /> Zum Video</a
                            >
                            <a
                                v-if="myService.city.google_access_token"
                                class="btn btn-light"
                                :href="dashboardUrl"
                                title="Öffnet das  Live-Dashboard zum Stream in einem neuen Fenster"
                                target="_blank"
                                rel="noopener noreferrer"
                                ><span class="mdi mdi-video" /> Zum Live-Dashboard</a
                            >
                        </FormGroup>
                    </div>
                </div>
            </div>
            <div
                v-if="myService.city.google_access_token"
                class="row"
            >
                <div class="col-md-6">
                    <FormTextarea
                        v-model="myService.youtube_prefix_description"
                        name="youtube_prefix_description"
                        label="Einleitender Text für die Beschreibung auf YouTube"
                    />
                </div>
                <div class="col-md-6">
                    <FormTextarea
                        v-model="myService.youtube_postfix_description"
                        name="youtube_postfix_description"
                        label="Ergänzender Text für die Beschreibung auf YouTube"
                    />
                </div>
            </div>
        </div>
        <hr />
        <div class="row">
            <div class="col-md-6">
                <FormInput
                    v-model="myService.recording_url"
                    name="recording_url"
                    label="URL zu einer Audioaufzeichnung des Gottesdiensts"
                />
            </div>
            <div class="col-md-6">
                <audio
                    v-if="myService.recording_url"
                    :src="myService.recording_url"
                    controls
                />
            </div>
        </div>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormGroup from '../../Ui/forms/FormGroup.vue'
const axios = window.axios

export default {
    name: 'StreamingTab',
    components: {
        FormGroup,
        FormTextarea,
        FormInput,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
    },
    data() {
        const myService = this.service
        if (!myService.offering_url) myService.offering_url = this.service.city.default_offering_url
        return {
            myService: myService,
            creatingStream: false,
        }
    },
    computed: {
        videoId() {
            let url = this.myService.youtube_url
            if (!url) return ''
            if (url.substr(-1) === '/') url = url.substr(0, -1)
            const tmp = url.split('/')
            return tmp[tmp.length - 1]
        },
        embedUrl() {
            if (!this.videoId) return ''
            return 'https://www.youtube.com/embed/' + this.videoId
        },
        dashboardUrl() {
            if (!this.videoId) return ''
            return 'https://studio.youtube.com/video/' + this.videoId + '/livestreaming'
        },
    },
    methods: {
        createLivestream() {
            this.creatingStream = true
            axios
                .get(route('broadcast.create', { service: this.service.id, json: 1 }))
                .then((response) => {
                    return response.data
                })
                .then((data) => {
                    this.creatingStream = false
                    this.myService.youtube_url = data.url
                })
        },
    },
}
</script>

<style scoped></style>
