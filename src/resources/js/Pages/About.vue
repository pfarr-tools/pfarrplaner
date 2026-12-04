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
    <admin-layout :title="'Über ' + appName">
        <div>
            <h2>{{ appName }}</h2>
            <br />
            <span v-if="appName != 'Pfarrplaner'">Pfarrplaner </span>v.{{ version }}-{{ env }} vom
            {{ moment(date).locale('de').format('LLLL') }}<br />
            Laravel {{ laravelVersion }} auf PHP {{ phpVersion }}
        </div>
        <p v-if="officialServer">
            Gehostet auf einem Server des
            <a
                href="https://wwww.kirchenbezirk-balingen.de/"
                target="_blank"
                >Evangelischen Kirchenbezirks Balingen</a
            >.
        </p>
        <p>
            Der Quellcode von Pfarrplaner ist als Open Source auf
            <a
                :href="repositoryUrl ?? undefined"
                target="_blank"
                >GitHub</a
            >
            verfügbar und steht unter der
            <a
                :href="repositoryUrl + '/blob/main/LICENSE'"
                target="_blank"
                >GNU General Public License (GPL) 3.0</a
            >
            oder höher.
        </p>
        <h3>Container und Dienste</h3>
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Dienst</th>
                    <th>Image</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="(service, name) in runtimeServices"
                    :key="name"
                >
                    <td>{{ name }}</td>
                    <td>
                        <code>{{ service.image }}</code>
                    </td>
                    <td>{{ service.status }}</td>
                </tr>
            </tbody>
        </table>
        <DonationNotice class="mb-4" />
        <hr class="my-3" />
        <VueMarkdown
            class="changelog"
            :source="changelog ?? ''"
        />
    </admin-layout>
</template>

<script>
import DonationNotice from '../components/Ui/DonationNotice.vue'
import VueMarkdown from 'vue-markdown-render'

export default {
    name: 'About',
    components: { DonationNotice, VueMarkdown },

    props: {
        version: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        date: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        changelog: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        env: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        phpVersion: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        laravelVersion: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        appName: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        repositoryUrl: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        runtime: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    computed: {
        officialServer() {
            return window.location.href.includes('.pfarrplaner.de')
        },
        /**
         * Liefert die Dienste aus den Laufzeit-Props mit geklärten Feldtypen.
         *
         * @returns {Record<string, { image: string, status: string }>} Dienste mit Image und Status.
         */
        runtimeServices() {
            const runtime = /** @type {Record<string, unknown>} */ (this.runtime ?? {})
            return /** @type {Record<string, { image: string, status: string }>} */ (
                /** @type {unknown} */ (runtime['services'] ?? {})
            )
        },
    },
}
</script>

<style scoped>
.changelog :deep(h1) {
    font-size: 2rem;
}

.changelog :deep(h2),
.changelog :deep(h3) {
    font-size: 1em;
    font-weight: bold;
}
</style>
