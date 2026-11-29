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
                <PeopleSelect
                    v-model="myService.ministriesByCategory['Vorsitz']"
                    label="Vorsitz"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
            <div class="col-md-6">
                <PeopleSelect
                    v-model="myService.ministriesByCategory['Protokoll']"
                    label="Schriftführung"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
        </div>
        <div>
            <label><span class="mdi mdi-account-multiple" /> Weitere Rollen</label>
        </div>
        <div class="row">
            <div class="col-md-6">
                <label>Rolle</label>
            </div>
            <div class="col-md-6">
                <label>Eingeteilte Personen</label>
            </div>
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
            <MinistryRow
                v-if="!['Protokoll', 'Vorsitz'].includes(String(title))"
                v-model="myService.ministriesByCategory"
                :title="String(title)"
                :members="members"
                :index="Number(index)"
                :people="people"
                :teams="teams"
                :ministries="ministries"
                :include-teams-from-city="myService.city"
                :city="myService.city"
                @delete="deleteRow"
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
import PeopleSelect from '../../Ui/elements/PeopleSelect.vue'
import MinistryRow from '../../Ui/elements/MinistryRow.vue'

export default {
    name: 'AttendanceTab',
    components: {
        MinistryRow,
        PeopleSelect,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
        locations: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            /** Ohne übergebene Orte bleibt die Auswahl leer. */
            default: () => [],
        },
        days: {
            type: Array,
            /** Ohne übergebene Tage werden keine zusätzlichen Termine angeboten. */
            default: () => [],
        },
        people: {
            type: Array,
            /** Ohne übergebene Personen bleibt die Auswahl leer. */
            default: () => [],
        },
        ministries: {
            type: Array,
            /** Ohne übergebene Dienste bleibt die Auswahl leer. */
            default: () => [],
        },
        teams: {
            type: Array,
            /** Ohne übergebene Teams bleibt die Auswahl leer. */
            default: () => [],
        },
    },
    emits: ['count'],
    data() {
        const myService = /** @type {any} */ ({
            ...this.service,
            ministriesByCategory: { ...(this.service.ministriesByCategory || {}) },
        })
        if (myService.ministriesByCategory.length === 0) myService.ministriesByCategory = {}
        if (undefined === myService.ministriesByCategory['Vorsitz'])
            myService.ministriesByCategory['Vorsitz'] = []
        if (undefined === myService.ministriesByCategory['Protokoll'])
            myService.ministriesByCategory['Protokoll'] = []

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
