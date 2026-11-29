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
    <div class="liturgical-info">
        <span v-if="liturgy.Bezeichnung">
            {{ liturgy.Bezeichnung }}
        </span>
        <span
            v-if="service.isAlternateProprium"
            class="mdi mdi-calendar text-warning"
            :title="'In den Gottesdiensteinstellungen wurde ein vom normalen Kalender abweichendes Proprium festgelegt.'"
        />
        <div v-if="liturgy.Predigt">
            <BibleReference :perikope="liturgy.Predigt" />
        </div>
        <div>
            <span
                class="mdi mdi-view-list indicator"
                :class="{ 'indicator-active': service.hasLiturgy }"
                :title="(service.hasLiturgy ? '' : 'keine ') + 'Liturgie vorhanden'"
            />
            <span
                class="mdi mdi-microphone indicator"
                :class="{ 'indicator-active': service.hasSermon }"
                :title="(service.hasSermon ? '' : 'keine ') + 'Predigt vorhanden'"
            />
        </div>
    </div>
</template>

<script>
import BibleReference from '../LiturgyEditor/Elements/BibleReference.vue'

export default {
    name: 'LiturgicalInfo',
    components: { BibleReference },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            liturgy: this.service.liturgicalInfo,
        }
    },
}
</script>

<style scoped lang="scss">
@use '../../../sass/theme' as theme;

.indicator {
    color: lightgrey;
}

.indicator-active {
    color: theme.theme-color('secondary');
}
</style>
