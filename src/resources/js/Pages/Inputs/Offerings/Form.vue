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
    <admin-layout title="Opferplan bearbeiten">
        <template #navbar-left>
            <NavButton
                type="secondary"
                icon="mdi mdi-projector-screen"
                title="Beameransicht umschalten"
                @click="beamerView = !beamerView"
            >
                {{ beamerView ? 'Normale Ansicht' : 'Beameransicht' }}
            </NavButton>
        </template>
        <template #after-flash>
            <div
                v-if="saving"
                class="alert alert-warning"
            >
                Änderungen werden gespeichert ... <span class="mdi mdi-spin mdi-loading" />
            </div>
            <div
                v-if="saved"
                class="alert alert-success"
            >
                <span class="mdi mdi-check" /> Änderungen wurden automatisch gespeichert.
            </div>
        </template>
        <div :class="{ 'beamer-view': beamerView }">
            <div class="row">
                <div class="col-md-12">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover d-md-table">
                            <thead>
                                <tr>
                                    <th>Gottesdienst</th>
                                    <th>Opferzweck</th>
                                    <th v-if="!beamerView">Anmerkungen</th>
                                    <th v-if="!beamerView">Opferzähler</th>
                                    <th v-if="!beamerView">Betrag</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="(row, rowIndex) in rows"
                                    :key="rowIndex"
                                >
                                    <td :class="row['cc'] ? '' : 'text-muted'">
                                        <span class="service-date">{{
                                            moment(row.date).format('DD.MM.YYYY')
                                        }}</span
                                        >, {{ row['timeText'] }}<br />
                                        {{ row['locationText'] }}
                                        <div>
                                            <span class="badge bg-secondary">{{
                                                row.city.name
                                            }}</span>
                                        </div>
                                        <div>
                                            <NavButton
                                                :key="row.slug"
                                                type="primary"
                                                icon="mdi mdi-pencil"
                                                force-icon
                                                class="btn-sm"
                                                force-no-text
                                                title="Gottesdienst bearbeiten (in neuem Tab)"
                                                @click="editService(row)"
                                            >
                                                Bearbeiten
                                            </NavButton>
                                            <NavButton
                                                v-if="hasMultipleServicesOnDate(row)"
                                                type="outline-secondary"
                                                class="btn-sm ms-1"
                                                title="Opferangaben für alle Gottesdienste an diesem Tag übernehmen"
                                                @click="applyOfferingToDate(row)"
                                            >
                                                Für alle an diesem Tag übernehmen
                                            </NavButton>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="offering-goal-field">
                                            <FormInput
                                                v-model="row.offering_goal"
                                                @input="serviceChanged(component, row)"
                                            />
                                        </div>
                                        <FormRadioGroup
                                            v-model="row.offering_type"
                                            :items="{
                                                '': 'Eigener Beschluss',
                                                eO: 'Empfohlenes Opfer',
                                                PO: 'Pflichtopfer',
                                            }"
                                            class="mt-1"
                                            @input="offeringTypeChanged(row, $event)"
                                        />
                                    </td>
                                    <td v-if="!beamerView">
                                        <FormInput
                                            v-model="row.offering_description"
                                            @input="serviceChanged(component, row)"
                                        />
                                    </td>
                                    <td v-if="!beamerView">
                                        <FormInput
                                            v-model="row.offerings_counter1"
                                            @input="serviceChanged(component, row)"
                                        />
                                        <FormInput
                                            v-model="row.offerings_counter2"
                                            class="mt-1"
                                            @input="serviceChanged(component, row)"
                                        />
                                    </td>
                                    <td v-if="!beamerView">
                                        <FormInput
                                            v-model="row.offering_amount"
                                            @input="serviceChanged(component, row)"
                                        />
                                    </td>
                                </tr>
                                <tr v-if="services.length === 0">
                                    <td
                                        colspan="5"
                                        class="text-center"
                                    >
                                        No results found
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </admin-layout>
</template>

<script>
const axios = window.axios
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import __ from 'lodash'
import FormRadioGroup from '../../../components/Ui/forms/FormRadioGroup.vue'

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Gottesdienst mit für Formulare immer gesetzten Opferfeldern.
 *
 * @typedef {import('../Types/PageTypes').OfferingService & {
 *     offering_goal: string | null,
 *     offering_type: string | null,
 *     offering_description: string | null,
 *     offerings_counter1: string | null,
 *     offerings_counter2: string | null,
 *     offering_amount: string | null
 * }} EditableOfferingService
 */

export default {
    name: 'OfferingForm',
    components: {
        FormRadioGroup,
        FormInput,
        NavButton,
    },
    props: {
        services: {
            /** @type {import('vue').PropType<import('../Types/PageTypes').OfferingService[]>} */
            type: Array,
            required: true,
        },
        users: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        ministries: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        teams: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        return {
            saving: false,
            saved: false,
            component: this,
            beamerView: false,
        }
    },
    computed: {
        /**
         * Liefert die Gottesdienste mit normalisierten Opferfeldern für die Formulare.
         *
         * @returns {EditableOfferingService[]} Gottesdienste mit gesetzten Opferfeldern.
         */
        rows() {
            return /** @type {EditableOfferingService[]} */ (/** @type {unknown} */ (this.services))
        },
    },
    methods: {
        serviceChanged: __.debounce((component, service) => {
            component.saveService(service)
        }, 1000),
        /**
         * Ändert die Opferart eines Gottesdienstes und speichert sie.
         *
         * @param {import('../Types/PageTypes').OfferingService} service Gottesdienst.
         * @param {string} offeringType Neue Opferart.
         * @returns {void}
         */
        offeringTypeChanged(service, offeringType) {
            service.offering_type = offeringType
            this.saveService(service)
        },
        /**
         * Speichert die Opferangaben eines Gottesdienstes.
         *
         * @param {import('../Types/PageTypes').OfferingService} service Zu speichernder Gottesdienst.
         * @returns {void}
         */
        saveService(service) {
            const data = {
                id: service.id,
                offering_goal: service.offering_goal ?? '',
                offering_type: service.offering_type ?? '',
                offering_text: service.offering_text ?? '',
                offering_description: service.offering_description ?? '',
                offerings_counter1: service.offerings_counter1 ?? '',
                offerings_counter2: service.offerings_counter2 ?? '',
                offering_amount: service.offering_amount ?? '',
            }
            this.saved = false
            this.saving = true
            this.$forceUpdate()

            axios.post(route('inputs.save', { input: 'offerings' }), data).then(() => {
                this.saving = false
                this.saved = true
                this.$forceUpdate()
            })
        },
        /**
         * Copy the offering details to all visible services on the same date.
         *
         * @param {import('../Types/PageTypes').OfferingService} service Quellgottesdienst.
         * @returns {void}
         */
        applyOfferingToDate(service) {
            const fields = [
                'offering_goal',
                'offering_text',
                'offering_type',
                'offering_description',
            ]
            const servicesOnDate = this.services.filter((candidate) =>
                this.isSameServiceDate(candidate, service),
            )

            servicesOnDate.forEach((candidate) => {
                fields.forEach((field) => {
                    candidate[field] = service[field] ?? ''
                })
                this.saveService(candidate)
            })
        },
        /**
         * Determine whether the date has more than one visible service.
         *
         * @param {import('../Types/PageTypes').OfferingService} service Gottesdienst, dessen Datum geprüft wird.
         * @returns {boolean} Whether the date has multiple visible services.
         */
        hasMultipleServicesOnDate(service) {
            return (
                this.services.filter((candidate) => this.isSameServiceDate(candidate, service))
                    .length > 1
            )
        },
        /**
         * Compare services by the displayed calendar date.
         *
         * @param {import('../Types/PageTypes').OfferingService} firstService Erster Gottesdienst.
         * @param {import('../Types/PageTypes').OfferingService} secondService Zweiter Gottesdienst.
         * @returns {boolean} Whether both services take place on the same date.
         */
        isSameServiceDate(firstService, secondService) {
            return (
                moment(firstService.date).format('YYYY-MM-DD') ===
                moment(secondService.date).format('YYYY-MM-DD')
            )
        },
        /**
         * Öffnet den Gottesdienst im Editor.
         *
         * @param {import('../Types/PageTypes').OfferingService} service Zu bearbeitender Gottesdienst.
         * @returns {void}
         */
        editService(service) {
            window.open(route('service.edit', { service: service.slug }))
        },
    },
}
</script>

<style scoped>
.alert.alert-success {
    animation: fadeOut 5s forwards;
}

.beamer-view {
    font-size: 3em;
}

.beamer-view :deep(.form-control),
.beamer-view :deep(.form-check-label),
.beamer-view :deep(.form-check-input) {
    font-size: 1em;
}

.beamer-view tbody tr:hover > * {
    background-color: #f8d7da !important;
    color: #842029;
}

.beamer-view .service-date {
    font-weight: 700;
}

.beamer-view .offering-goal-field :deep(.form-control) {
    /* 1.1667em of the 3em beamer size equals approximately 3.5em overall. */
    font-size: 1.1667em;
    font-weight: 700;
}
</style>
