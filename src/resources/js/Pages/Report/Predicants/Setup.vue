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
    <admin-layout :title="labels.predicant + 'nenanforderung erstellen'">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                :title="labels.predicant + 'nenanforderung erstellen'"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'predicants' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCities"
                name="cities[]"
                :label="labels.predicant + 'nen für folgende Kirchengemeinden anfordern'"
                :options="cities"
                multiple
            />
            <FormDateRangePicker
                v-model:from="from"
                v-model:to="to"
                label="Gottesdienste von"
                iso-date
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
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
    },
    data() {
        let from = moment().date(1).month(7)
        if (parseInt(moment().format('MMDD')) <= 1101)
            from = moment().date(1).month(2).add(1, 'years')
        if (parseInt(moment().format('MMDD')) <= 701) from = moment().date(1).month(10)
        if (parseInt(moment().format('MMDD')) <= 301) from = moment().date(1).month(6)
        const to = moment(from)
        to.add(4, 'months').subtract(1, 'day')

        const firstCity = this.cities[0]
        return {
            myCities:
                firstCity && typeof firstCity === 'object' && 'id' in firstCity
                    ? [firstCity['id']]
                    : [],
            from,
            to,
        }
    },
    computed: {
        /**
         * Liefert die Beschriftungen aus den Inertia-Seiten-Props.
         *
         * @returns {import('../../Inputs/Types/PageTypes').PageLabels} Beschriftungen.
         */
        labels() {
            const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return pageProps.labels
        },
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'predicants' }), {
                cities: this.myCities,
                start: this.from,
                end: this.to,
            })
        },
    },
}
</script>

<style scoped></style>
