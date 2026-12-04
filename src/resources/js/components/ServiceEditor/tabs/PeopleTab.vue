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
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.pastors"
                    name="participants[P][]"
                    :label="labels.pastor"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
                <FormCheck
                    v-model="myService.need_predicant"
                    name="need_predicant"
                    :label="'Für diesen Gottesdienst wird ein:e ' + labels.predicant + ' benötigt.'"
                />
            </div>
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.organists"
                    name="participants[O][]"
                    :label="labels.organist"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
            <div class="col-md-4">
                <PeopleSelect
                    v-model="myService.sacristans"
                    name="participants[M][]"
                    :label="labels.sacristan"
                    :people="people"
                    :teams="teams"
                    :include-teams-from-city="myService.city"
                    :city="myService.city"
                    @count="updatePeopleCounter"
                />
            </div>
        </div>
        <hr />
        <FormRadioGroup
            v-model="myService.wtc_category"
            name="wtc_category"
            label="Einstufung für Hauptamtliche mit AZE"
            :items="{
                '': 'ohne Kategorie',
                HG: 'Hauptgottesdienst',
                WG: 'Weiterer Gottesdienst',
            }"
        />
        <hr />
        <div>
            <label><span class="mdi mdi-account-multiple" /> Weitere Dienste</label>
        </div>
        <div class="row">
            <div class="col-md-6">
                <label>Dienstbeschreibung</label>
            </div>
            <div class="col-md-6">
                <label>Eingeteilte Personen</label>
            </div>
        </div>
        <MinistryRow
            v-for="(members, title, index) in myService.ministriesByCategory"
            :key="
                'ministry_rows' +
                Object.entries(myService.ministriesByCategory).length +
                '_' +
                index
            "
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
        <button
            class="btn btn-light btn-sm"
            @click.prevent.stop="addRow"
        >
            Reihe hinzufügen
        </button>
        <hr />
        <div>
            <button
                class="btn btn-light"
                title="Liste der Beteiligten ('Credits') kopieren"
                @click.prevent="copyCredits"
            >
                <span class="mdi mdi-content-copy" />
                <span class="d-none d-md-inline">Liste der Beteiligten ("Credits") kopieren</span>
            </button>
            <div
                v-if="creditsCopied"
                class="alert alert-info alert-dismissible fade show mt-2"
            >
                Die Liste der Beteiligten wurde in die Zwischenablage kopiert.
                <button
                    type="button"
                    class="close"
                    data-dismiss="alert"
                    aria-label="Close"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import PeopleSelect from '../../Ui/elements/PeopleSelect.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import MinistryRow from '../../Ui/elements/MinistryRow.vue'
import FormRadioGroup from '../../Ui/forms/FormRadioGroup.vue'

/**
 * Service fields used by the people editor.
 *
 * @typedef {Object} PeopleService
 * @property {import('../types').ServicePerson[]} pastors Assigned pastors.
 * @property {import('../types').ServicePerson[]} organists Assigned organists.
 * @property {import('../types').ServicePerson[]} sacristans Assigned sacristans.
 * @property {import('../types').MinistryCategories} ministriesByCategory People grouped by ministry.
 * @property {Record<string, unknown>} city City of the service.
 * @property {boolean | number} need_predicant Whether a predicant is required.
 * @property {string} wtc_category WTC category of the service.
 * @property {string | null} [location] Regular location of the service.
 * @property {string | null} [special_location] Special location of the service.
 */

export default {
    name: 'PeopleTab',
    components: {
        FormRadioGroup,
        MinistryRow,
        PeopleSelect,
        FormCheck,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        locations: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        days: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        people: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        ministries: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        teams: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    emits: ['count'],
    data() {
        const myService = /** @type {PeopleService} */ (this.service)
        const ministriesByCategory =
            /** @type {import('../types').MinistryCategories & {length?: number}} */ (
                myService.ministriesByCategory
            )
        if (!ministriesByCategory || ministriesByCategory.length === 0)
            myService.ministriesByCategory = {}
        if (Array.isArray(myService.ministriesByCategory)) myService.ministriesByCategory = {}
        if (!myService.ministriesByCategory) myService.ministriesByCategory = {}
        /** @type {string[]} */
        const defaultMinistries =
            /** @type {string[]} */ (myService.city['default_ministries']) || []
        defaultMinistries.forEach((ministry) => {
            if (
                myService.ministriesByCategory[ministry] === undefined ||
                myService.ministriesByCategory[ministry] === null
            )
                myService.ministriesByCategory[ministry] = []
        })

        return {
            myService,
            myLocation: myService.location || myService.special_location,
            locationUpdating: false,
            creditsCopied: false,
        }
    },
    computed: {
        /**
         * Localized role labels provided by Inertia.
         *
         * @returns {import('../types').ServiceLabels} Role labels.
         */
        labels() {
            return /** @type {import('../types').ServiceLabels} */ (this.$page.props.labels)
        },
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
        /** Copy the list of involved people to the clipboard. */
        copyCredits() {
            /** @type {Record<string, string[]>} */
            const credits = { Liturgie: [], Orgel: [] }
            const sacristanKey = this.labels.sacristan.replaceAll(':in', '')
            credits[sacristanKey] = []
            const liturgyCredits = credits['Liturgie'] ?? []
            const organCredits = credits['Orgel'] ?? []
            const sacristanCredits = credits[sacristanKey] ?? []

            /** @type {import('../types').ServicePerson[]} */
            const pastors = this.myService.pastors || []
            pastors.forEach((person) => {
                liturgyCredits.push(person.name)
            })
            /** @type {import('../types').ServicePerson[]} */
            const organists = this.myService.organists || []
            organists.forEach((person) => {
                organCredits.push(person.name)
            })
            /** @type {import('../types').MinistryCategories} */
            const ministriesByCategory = this.myService.ministriesByCategory || {}
            Object.entries(ministriesByCategory).forEach(([category, people]) => {
                const names = credits[category] ?? []
                credits[category] = names
                people.forEach((person) => {
                    names.push(person.name)
                })
            })
            /** @type {import('../types').ServicePerson[]} */
            const sacristans = this.myService.sacristans || []
            sacristans.forEach((person) => {
                sacristanCredits.push(person.name)
            })

            /** @type {string[]} */
            const creditsText = []
            Object.entries(credits).forEach(([category, names]) => {
                creditsText.push(category + ': ' + names.join(', '))
            })
            navigator.clipboard.writeText(creditsText.join(' · ')).then(() => {
                this.creditsCopied = true
            })
        },
        updatePeopleCounter() {
            this.$emit('count')
        },
    },
}
</script>

<style scoped></style>
