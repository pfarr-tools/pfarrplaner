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
    <Modal
        title="Liturgische Informationen"
        :allow-cancel="false"
        close-button-label="Schließen"
        @close="$emit('close')"
    >
        <img
            class="img-fluid"
            :src="'https://www.kirchenjahr-evangelisch.de/' + liturgy['litDetailsImage']"
        />
        <h3>{{ liturgy['title'] }}</h3>
        <h4 v-if="liturgy['litProfileTitle']">
            {{ liturgy['litProfileTitle'] }}
        </h4>
        <h5>Kernaussage</h5>
        <p><RichText :html="liturgy['litProfileGist']" /></p>
        <h5>{{ liturgy['litDetailsHeadline'] }}</h5>
        <p><RichText :html="liturgy['litDetailsTeaser']" /></p>
        <p><RichText :html="liturgy['litDetailsText']" /></p>
        <h5>{{ liturgy['litRitesTitle'] }}</h5>
        <p><RichText :html="liturgy['litRitesTeaser']" /></p>
        <div><RichText :html="liturgy['litRitesText']" /></div>
        <hr />
        <small
            >Quelle:
            <a
                :href="'https://www.kirchenjahr-evangelisch.de/article.php#' + liturgy['dayId']"
                target="_blank"
                >kirchenjahr-evangelisch.de</a
            >
            <span v-if="liturgy['litDetailsImageCopyright']"
                >, Bild: {{ liturgy['litDetailsImageCopyright'] }}</span
            >
        </small>
    </Modal>
</template>

<script>
import Modal from '../../Ui/modals/Modal.vue'
import RichText from '@/components/Ui/elements/RichText.vue'
export default {
    name: 'InfoWindow',
    components: { Modal, RichText },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    emits: ['close'],
    data() {
        return {
            liturgy: this.service.liturgicalInfo,
        }
    },
}
</script>

<style scoped></style>
