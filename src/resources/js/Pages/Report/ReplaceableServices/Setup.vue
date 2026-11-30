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
    <admin-layout title="Zu vertretende Dienste für eine Person finden">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Zu vertretende Dienste für eine Person finden"
                @click="renderReport"
            />
            <NavButton
                title="Zur Übersicht der Diensten mit Möglichkeit zum Eintragen"
                icon="mdi mdi-list"
                class="ms-1"
                @click="wizard"
            >
                Direkt eintragen
            </NavButton>
        </template>
        <form
            :key="myAction"
            method="post"
            :action="myAction"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myUser"
                name="person"
                label="Nach folgender Person suchen"
                :options="users"
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Dienste von"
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
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
export default {
    name: 'Setup',
    components: {
        NavButton,
        FormDateRangePicker,
        FormCsrfToken,
        FormSelectize,
        SaveButton,
    },
    props: {
        users: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            myUser: pageProps.currentUser.data.id,
            myStart: moment(),
            myEnd: moment().endOf('year'),
            myAction: route('reports.render', { report: 'replaceableServices' }),
        }
    },
    methods: {
        renderReport() {
            this.myAction = route('reports.render', { report: 'replaceableServices' })
            submitReportForm(this.myAction, {
                person: this.myUser,
                start: this.myStart,
                end: this.myEnd,
            })
        },
        wizard() {
            this.myAction = route('report.step', { report: 'replaceableServices', step: 'wizard' })
            submitReportForm(this.myAction, {
                person: this.myUser,
                start: this.myStart,
                end: this.myEnd,
            })
        },
    },
}
</script>

<style scoped></style>
