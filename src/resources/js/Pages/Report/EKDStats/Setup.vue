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
    <admin-layout title="EKD-Statistikbericht erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="EKD-Statistikbericht erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'eKDStats' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCities"
                name="cities[]"
                label="Themenplan für folgende Kirchengemeinden erstellen"
                :options="cities"
                multiple
            />
            <FormInput
                v-model="myYear"
                name="year"
                label="Jahr"
                type="number"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'

/** @typedef {{ id: string | number, [key: string]: unknown }} CityRecord */

export default {
    name: 'Setup',
    components: { FormInput, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        const cities = /** @type {CityRecord[]} */ (/** @type {unknown} */ (this.cities))
        const firstCityId = cities[0]?.id

        return {
            myUser: pageProps.currentUser.data.id,
            myCities: firstCityId === undefined ? [] : [firstCityId],
            myYear: moment().subtract(1, 'year').format('YYYY'),
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'eKDStats' }), {
                cities: this.myCities,
                year: this.myYear,
            })
        },
    },
}
</script>

<style scoped></style>
