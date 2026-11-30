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
    <admin-layout title="Quartalsprogramm erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Quartalsprogramm erstellen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'quarterlyEvents' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormInput
                v-model="myTitle"
                name="title"
                label="Titel"
            />
            <FormSelectize
                v-model="myLocation"
                name="location"
                label="Liste für folgenden Veranstaltungsort"
                :options="locations"
            />
            <FormSelectize
                v-model="myQuarter"
                name="quarter"
                label="Quartal"
                :options="quarters"
            />
            <div class="form-group">
                <!-- Radio group !-->
                <label class="control-label">Folgende Informationen mit einbeziehen:</label>
                <div class="form-check">
                    <input
                        v-model="includePastor"
                        class="form-check-input"
                        type="checkbox"
                        name="includePastor"
                        value="1"
                    />
                    <label
                        class="form-check-label"
                        for="includePastor"
                        >{{ globalLabels.pastor }}</label
                    >
                </div>
                <div class="form-check">
                    <input
                        v-model="includeOrganist"
                        class="form-check-input"
                        type="checkbox"
                        name="includeOrganist"
                        value="1"
                    />
                    <label
                        class="form-check-label"
                        for="includeOrganist"
                        >{{ globalLabels.organist }}</label
                    >
                </div>
                <div class="form-check">
                    <input
                        v-model="includeSacristan"
                        class="form-check-input"
                        type="checkbox"
                        name="includeSacristan"
                        value="1"
                    />
                    <label
                        class="form-check-label"
                        for="includeSacristan"
                        >{{ globalLabels.sacristan }}</label
                    >
                </div>
                <div class="form-check">
                    <input
                        v-model="includeDescription"
                        class="form-check-input"
                        type="checkbox"
                        name="includeDescription"
                        value="1"
                    />
                    <label
                        class="form-check-label"
                        for="includeDescription"
                        >Besonderheiten</label
                    >
                </div>
            </div>
            <FormTextarea
                v-model="myNotes1"
                name="notes1"
                label="Hinweise vor der Übersicht der Gottesdienste"
            />
            <FormTextarea
                v-model="myNotes2"
                name="notes2"
                label="Hinweise nach der Übersicht der Gottesdienste"
            />
            <FormCheck
                v-model="myIncludeContact"
                name="includeContact"
                label="Meine Kontaktdaten für weitere Informationen mit aufnehmen"
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
export default {
    name: 'Setup',
    components: {
        FormCheck,
        FormTextarea,
        FormInput,
        FormCsrfToken,
        FormSelectize,
        SaveButton,
    },
    props: {
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const quarters = []
        for (let year = moment().year(); year <= moment().year() + 4; year++) {
            for (let q = 1; q <= 4; q++) {
                const qStart = String(year) + '-' + String((q - 1) * 3 + 1).padStart(2, '0') + '-01'
                if (moment(qStart) >= moment())
                    quarters.push({
                        id: qStart,
                        name: String(year) + ' / ' + String(q),
                    })
            }
        }

        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        /** @type {{ id: number | string } | undefined} */
        const firstLocation = /** @type {{ id: number | string } | undefined} */ (
            /** @type {unknown} */ (this.locations[0])
        )

        return {
            myTitle: /** @type {string} */ (
                pageProps.settings['quarterly_events_report_title'] ?? ''
            ),
            myLocation: firstLocation ? firstLocation.id : null,
            myUser: pageProps.currentUser.data.id,
            myStart: moment(),
            myEnd: moment().endOf('year'),
            quarters,
            myQuarter: quarters[0]?.id ?? '',
            myNotes1: /** @type {string} */ (
                pageProps.settings['quarterly_events_report_notes1'] ?? ''
            ),
            myNotes2: /** @type {string} */ (
                pageProps.settings['quarterly_events_report_notes2'] ?? ''
            ),
            myIncludeContact: true,
            includePastor: true,
            includeOrganist: true,
            includeSacristan: true,
            includeDescription: true,
            globalLabels: pageProps.labels,
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'quarterlyEvents' }), {
                title: this.myTitle,
                location: this.myLocation,
                quarter: this.myQuarter,
                includePastor: this.includePastor,
                includeOrganist: this.includeOrganist,
                includeSacristan: this.includeSacristan,
                includeDescription: this.includeDescription,
                notes1: this.myNotes1,
                notes2: this.myNotes2,
                includeContact: this.myIncludeContact,
            })
        },
    },
}
</script>

<style scoped></style>
