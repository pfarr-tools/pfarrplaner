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
    <admin-layout title="Gottesdienstliste für den Gemeindebrief erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Gottesdienstliste für den Gemeindebrief erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'bulletin' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCities"
                name="includeCities[]"
                label="Folgende Kirchengemeinden mit einbeziehen"
                :options="cities"
                multiple
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Gottesdienste von"
                iso-date
            />
            <div class="row">
                <div
                    v-for="format in formatList"
                    :key="format"
                    class="col-6"
                >
                    <label>
                        <input
                            v-model="myFormat"
                            type="radio"
                            name="format"
                            :value="format"
                        />
                        Format: <b>{{ format }}</b
                        ><br /> </label
                    ><br />
                    <img
                        class="img-fluid"
                        :src="'/img/bulletin/' + slug(format) + '.jpg'"
                        :alt="'Vorschau des Gemeindebrief-Formats ' + format"
                    />
                </div>
            </div>
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import { kebabCase } from 'lodash'
import { submitReportForm } from '../../../helpers/submitReportForm'

/**
 * Normalisiert die gelieferten Berichtsformate zu einer Liste von Namen.
 *
 * @param {Record<string, unknown> | null | undefined} formats Gelieferte Formate.
 * @returns {string[]} Verfügbare Formatsnamen.
 */
function normalizeFormats(formats) {
    if (!formats || !Array.isArray(formats)) return []

    /** @type {string[]} */
    const names = []
    for (const format of formats) {
        if (typeof format === 'string') names.push(format)
    }
    return names
}

export default {
    name: 'Setup',
    components: { FormDateRangePicker, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        formats: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        const firstCity = this.cities[0]
        const firstCityId =
            firstCity && typeof firstCity === 'object' && 'id' in firstCity
                ? firstCity.id
                : undefined
        const formats = normalizeFormats(this.formats)

        return {
            myCities: firstCityId !== undefined ? [firstCityId] : null,
            myStart: moment().date(1).add(1, 'months'),
            myEnd: moment().date(1).add(4, 'months').subtract(1, 'day'),
            myFormat: formats.length ? formats[0] : null,
        }
    },
    computed: {
        /**
         * Liefert die verfügbaren Berichtsformate für die Auswahl.
         *
         * @returns {string[]} Formatsnamen.
         */
        formatList() {
            return normalizeFormats(this.formats)
        },
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'bulletin' }), {
                includeCities: this.myCities,
                start: this.myStart,
                end: this.myEnd,
                format: this.myFormat,
            })
        },
        /**
         * Bildet aus einem Titel einen URL-Slug.
         *
         * @param {string} s Titel.
         * @returns {string} URL-Slug.
         */
        slug(s) {
            return kebabCase(s)
        },
    },
}
</script>

<style scoped></style>
