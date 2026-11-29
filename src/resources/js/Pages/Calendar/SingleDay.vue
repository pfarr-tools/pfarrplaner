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
    <admin-layout
        :title="today.format('ddd, DD. MMMM YYYY') + ' (' + city.name + ')'"
        no-content-header
    >
        <template #navbar-left>
            <a
                class="btn btn-light"
                :href="route('calendar', { date: today.format('YYYY-MM') })"
            >
                <span class="mdi mdi-calendar" /> {{ today.format('MMMM YYYY') }}
            </a>
        </template>
        <table class="table calendar-month">
            <thead>
                <tr>
                    <th>
                        <div class="card card-effect">
                            <div
                                :class="{
                                    'card-header': 1,
                                    'day-header-So': Number(today.format('E')) === 7,
                                }"
                            >
                                {{ today.format('dddd') }}
                            </div>
                            <div class="card-body">
                                {{ today.format('D') }}
                            </div>
                            <div class="liturgy">
                                <div
                                    v-if="liturgy.perikope"
                                    class="liturgy-sermon"
                                >
                                    <div
                                        :class="liturgy.litColor"
                                        class="liturgy-color"
                                        :title="liturgy.feastCircleName"
                                    />
                                    <a
                                        :href="liturgy.currentPerikopeLink"
                                        target="_blank"
                                    >
                                        {{ liturgy.currentPerikope }}
                                    </a>
                                </div>
                            </div>
                            <div
                                v-if="liturgy.title"
                                class="card-footer day-name"
                                :title="liturgy.litProfileGist"
                            >
                                {{ liturgy.title }}
                            </div>
                        </div>
                    </th>
                </tr>
                <tr>
                    <th class="text-center">
                        {{ city.name }}
                        <div
                            v-if="absences.length && can('urlaub-lesen')"
                            class="my-1"
                        >
                            <div
                                v-for="(absence, absenceIndex) in absences"
                                :key="absenceIndex"
                                class="vacation me-1"
                                :absence="absence"
                                :title="
                                    absence.user.name +
                                    ': ' +
                                    absence.reason +
                                    ' (' +
                                    absence.durationText +
                                    ') ' +
                                    replacementText(absence)
                                "
                            >
                                <span class="mdi mdi-earth" /> {{ absence.user.last_name }}
                            </div>
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <CalendarCell
                        :day="day"
                        :services="services"
                        :city="city"
                        :can-create="canCreate"
                        :uncollapsed="true"
                    />
                </tr>
            </tbody>
        </table>
    </admin-layout>
</template>

<script>
import CalendarCell from '../../components/Calendar/Cell.vue'

export default {
    name: 'SingleDay',
    components: { CalendarCell },
    provide() {
        return {
            settings: this.$page.props.settings || {},
        }
    },
    props: {
        services: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
        day: {
            /** @type { import('vue').PropType<any> } */
            type: String,
            required: true,
        },
        city: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            required: true,
        },
        absences: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            required: true,
        },
        canCreate: {
            /** @type { import('vue').PropType<any> } */
            type: Boolean,
            default: false,
        },
    },
    data() {
        return {
            today: moment(this.day).locale('de'),
            liturgy: this.services.length > 0 ? this.services[0].liturgicalInfo : {},
        }
    },
    methods: {
        back() {
            window.history.back()
        },
        /**
         * Prüft eine Berechtigung über das global registrierte LaravelPermission-Plugin.
         *
         * @param {string} permission Zu prüfende Berechtigung.
         * @returns {boolean} Ob die Berechtigung erteilt ist.
         */
        can(permission) {
            const plugin = /** @type {{ $can: (permission: string) => boolean }} */ (
                /** @type {unknown} */ (this)
            )
            return plugin.$can(permission)
        },
        /**
         * Formatiert den Vertretungshinweis einer Abwesenheit.
         *
         * @param {import('../Absences/PlannerTypes').PlannerAbsence} absence Abwesenheitseintrag.
         * @returns {string} Vertretungshinweis in Klammern oder ein leerer String.
         */
        replacementText: function (absence) {
            return absence.replacementText ? '[V: ' + absence.replacementText + ']' : ''
        },
    },
}
</script>

<style scoped></style>
