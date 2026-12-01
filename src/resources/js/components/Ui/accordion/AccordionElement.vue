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
    <Card>
        <CardHeader :id="'heading' + uid">
            <h2 class="mb-0">
                <button
                    class="btn btn-block text-left pl-0 accordion-button"
                    :class="{ collapsed: !open }"
                    type="button"
                    data-bs-toggle="collapse"
                    :data-target="'#collapse' + uid"
                    aria-expanded="false"
                    :aria-controls="'collapse' + uid"
                    @click="open = !open"
                >
                    <span
                        v-if="icon"
                        :class="icon"
                    />
                    <img
                        v-if="image"
                        alt=""
                        class="mx-2"
                        style="max-height: 2em"
                        :src="image"
                    />
                    {{ title }}
                </button>
            </h2>
        </CardHeader>
        <div
            :id="'collapse' + uid"
            class="collapse"
            :class="{ show: open }"
            :aria-labelledby="'heading' + uid"
            :data-parent="'#' + accordionId"
        >
            <CardBody>
                <slot />
            </CardBody>
        </div>
    </Card>
</template>

<script>
import Card from '../cards/card.vue'
import CardHeader from '../cards/cardHeader.vue'
import CardBody from '../cards/cardBody.vue'
import { inject } from 'vue'
import { uid } from '../../../libraries/uid'
export default {
    name: 'AccordionElement',
    components: { CardBody, CardHeader, Card },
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
        image: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
    },
    setup() {
        return {
            accordionId: inject('accordionId', ''),
        }
    },
    data() {
        return {
            open: false,
            uid: uid(),
        }
    },
}
</script>

<style scoped>
.btn.accordion-button {
    background-color: transparent !important;
    border-width: 0 !important;
}

.btn.accordion-button:focus {
    box-shadow: none;
}
</style>
