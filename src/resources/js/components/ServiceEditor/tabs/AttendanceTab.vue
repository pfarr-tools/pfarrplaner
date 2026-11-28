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
    <div class="people-tab">
        <div class="row">
            <div class="col-md-6">
                <people-select
                    label="Vorsitz"
                    :people="people"
                    :teams="teams"
                    v-model="myService.ministriesByCategory['Vorsitz']"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
            <div class="col-md-6">
                <people-select
                    label="Schriftführung"
                    :people="people"
                    :teams="teams"
                    v-model="myService.ministriesByCategory['Protokoll']"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
        </div>
        <div>
            <label><span class="mdi mdi-account-multiple"></span> Weitere Rollen</label>
        </div>
        <div class="row">
            <div class="col-md-6"><label>Rolle</label></div>
            <div class="col-md-6"><label>Eingeteilte Personen</label></div>
        </div>
        <template
            v-for="(members, title, index) in myService.ministriesByCategory"
            :key="
                'ministry_rows' +
                Object.entries(myService.ministriesByCategory).length +
                '_' +
                index
            "
        >
            <ministry-row
                v-if="!['Protokoll', 'Vorsitz'].includes(String(title))"
                :title="String(title)"
                :members="members"
                :index="Number(index)"
                :people="people"
                :teams="teams"
                :ministries="ministries"
                v-model="myService.ministriesByCategory"
                @delete="deleteRow"
                :include-teams-from-city="myService.city"
                :city="myService.city"
                @count="updatePeopleCounter"
            />
        </template>
        <button
            class="btn btn-light btn-sm"
            @click.prevent.stop="addRow"
        >
            Reihe hinzufügen
        </button>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import LocationSelect from '../../Ui/elements/LocationSelect.vue'
import DaySelect from '../../Ui/elements/DaySelect.vue'
import PeopleSelect from '../../Ui/elements/PeopleSelect.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import MinistryRow from '../../Ui/elements/MinistryRow.vue'
import FormRadioGroup from '../../Ui/forms/FormRadioGroup.vue'

export default {
    name: 'AttendanceTab',
    components: {
        FormRadioGroup,
        MinistryRow,
        PeopleSelect,
        DaySelect,
        LocationSelect,
        FormInput,
        FormCheck,
    },
    props: {
        service: { type: Object, required: true },
        locations: { type: Array, default: () => [] },
        days: { type: Array, default: () => [] },
        people: { type: Array, default: () => [] },
        ministries: { type: Array, default: () => [] },
        teams: { type: Array, default: () => [] },
    },
    data() {
        if (!this.service.ministriesByCategory) this.service.ministriesByCategory = {}
        if (this.service.ministriesByCategory.length == 0) this.service.ministriesByCategory = {}
        if (undefined === this.service.ministriesByCategory['Vorsitz'])
            this.service.ministriesByCategory['Vorsitz'] = []
        if (undefined === this.service.ministriesByCategory['Protokoll'])
            this.service.ministriesByCategory['Protokoll'] = []

        let myService = this.service

        return {
            myService,
        }
    },
    methods: {
        addRow() {
            this.myService.ministriesByCategory['Neuer Dienst'] = []
            this.$forceUpdate()
        },
        /**
         * Remove a ministry category from the service.
         *
         * @param {string} category Name of the ministry category.
         */
        deleteRow(category) {
            delete this.myService.ministriesByCategory[category]
            this.updatePeopleCounter()
            this.$forceUpdate()
        },
        updatePeopleCounter() {
            this.$emit('count')
        },
    },
}
</script>

<style scoped></style>
