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
    <admin-layout title="Urlaubsantrag erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Urlaubsantrag erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'leaveRequestForm' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myAbsence"
                name="absence"
                label="Abwesenheitseintrag"
                :options="myAbsences"
            />
            <input
                v-model="myAbsence"
                type="hidden"
                name="absence"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Abwesenheitseintrag in der Auswahl des Urlaubsantrags.
 *
 * @typedef {{ id: number | string, name?: string, durationText: string, reason: string, [key: string]: unknown }} AbsenceOption
 */

export default {
    name: 'Setup',
    components: { FormCsrfToken, FormSelectize, SaveButton },
    props: {
        absences: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        const myAbsences = /** @type {AbsenceOption[]} */ (this.absences)

        for (const key in myAbsences) {
            const absence = myAbsences[key]
            if (!absence) continue
            absence.name = absence.durationText + ' ' + absence.reason
        }

        return {
            myAbsence: myAbsences.length ? (myAbsences[0]?.id ?? null) : null,
            myAbsences,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'leaveRequestForm' }), {
                absence: this.myAbsence,
            })
        },
    },
}
</script>

<style scoped></style>
