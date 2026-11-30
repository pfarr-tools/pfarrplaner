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
    <div class="external-content-tab">
        <fieldset>
            <legend>Homepage</legend>
            <FormInput
                v-model="editedUser.own_website"
                name="own_website"
                label="Eigene Homepage"
                help="URL der eigenen Homepage"
                placeholder="https://..."
            />
        </fieldset>
        <fieldset>
            <legend>Podcast</legend>
            <FormInput
                v-model="editedUser.own_podcast_title"
                name="own_podcast_title"
                label="Titel"
            />
            <FormInput
                v-model="editedUser.own_podcast_url"
                name="own_podcast_url"
                label="Adresse"
                placeholder="https://..."
                help="URL des eigenen Podcasts"
            />
            <FormCheck
                v-model="editedUser.own_podcast_spotify"
                name="own_podcast_spotify"
                label="Auf Spotify verfügbar"
            />
            <FormCheck
                v-model="editedUser.own_podcast_itunes"
                name="own_podcast_itunes"
                label="Auf iTunes verfügbar"
            />
        </fieldset>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'

/**
 * @typedef {Object} ExternalContent
 * @property {string | null} own_website Adresse der eigenen Homepage.
 * @property {string | null} own_podcast_title Titel des eigenen Podcasts.
 * @property {string | null} own_podcast_url Adresse des eigenen Podcasts.
 * @property {boolean} own_podcast_spotify Auf Spotify verfügbar.
 * @property {boolean} own_podcast_itunes Auf iTunes verfügbar.
 */

export default {
    name: 'ExternalContentTab',
    components: { FormCheck, FormInput },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
    },
    data() {
        return {
            editedUser: /** @type {ExternalContent} */ (/** @type {unknown} */ (this.user)),
        }
    },
}
</script>

<style scoped></style>
