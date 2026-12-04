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
        :title="
            myLocation ? myLocation.name + ' bearbeiten' : 'Kirche / Gottesdienstort bearbeiten'
        "
    >
        <template #navbar-left>
            <SaveButton @click="saveLocation" />
            <NavButton
                v-if="myLocation.id"
                title="Bereich hinzufügen"
                class="ms-1"
                type="success"
                icon="mdi mdi-plus"
            >
                Bereich hinzufügen
            </NavButton>
            <NavButton
                v-if="myLocation.id"
                title="Reihe hinzufügen"
                class="ms-1"
                type="success"
                icon="mdi mdi-plus"
                @click="addRow"
            >
                Reihe hinzufügen
            </NavButton>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    :active-tab="activeTab"
                    title="Allgemeines"
                />
                <TabHeader
                    id="seating"
                    :active-tab="activeTab"
                    title="Sitzplätze"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <FormInput
                    v-model="myLocation.name"
                    name="name"
                    label="Name"
                />
                <FormSelectize
                    v-model="myLocation.city_id"
                    name="city_id"
                    label="Kirchengemeinde"
                    :options="cities"
                />
                <FormInput
                    v-model="myLocation.default_time"
                    name="default_time"
                    label="Gottesdienst um"
                />
                <LocationSelect
                    v-model="myLocation.alternate_location_id"
                    name="alternate_location_id"
                    label="Wenn parallel Kindergottesdienst stattfindet, dann normalerweise hier"
                    :locations="alternateLocations"
                />
                <FormInput
                    v-model="myLocation.at_text"
                    name="at_text"
                    label="Ortsangabe, wenn ein Gottesdienst hier stattfindet"
                />
                <FormInput
                    v-model="myLocation.general_location_name"
                    name="general_location_name"
                    label="Allgemeine Ortsangabe"
                    placeholder="z.B. in Tailfingen"
                />
                <FormTextarea
                    v-model="myLocation.instructions"
                    name="instructions"
                    label="'Wichtige Informationen für Besucher"
                />
            </Tab>
            <Tab
                id="seating"
                :active-tab="activeTab"
            >
                <Dataset
                    :ds-data="mySeatingRows"
                    ds-sort-by="title"
                    :ds-search-in="['title', 'sectionTitle']"
                    :ds-search-as="{}"
                >
                    <DatasetSearch
                        ref="search"
                        ds-search-placeholder="Suchen..."
                        autofocus
                    />
                    <div class="row">
                        <div class="col-md-12">
                            <div class="table-responsive">
                                <table class="table table-striped table-hover d-md-table">
                                    <thead>
                                        <tr>
                                            <th>Bereich</th>
                                            <th>Bezeichnung</th>
                                            <th>Sitzplätze</th>
                                            <th>Teilung möglich</th>
                                            <th />
                                        </tr>
                                    </thead>
                                    <DatasetItem tag="tbody">
                                        <template #default="{ row }">
                                            <tr>
                                                <td>
                                                    <SeatingLabel :value="row.seating_section" />
                                                    <div class="seating-section-buttons">
                                                        <NavButton
                                                            class="btn-sm"
                                                            type="light"
                                                            icon="mdi mdi-pencil"
                                                            title="Bereich bearbeiten"
                                                            force-icon
                                                            force-no-text
                                                            @click="
                                                                editSection(row.seating_section)
                                                            "
                                                        />
                                                        <NavButton
                                                            class="btn-sm"
                                                            type="danger"
                                                            icon="mdi mdi-delete"
                                                            title="Reihe löschen"
                                                            force-icon
                                                            force-no-text
                                                            @click="
                                                                deleteSection(row.seating_section)
                                                            "
                                                        />
                                                    </div>
                                                </td>
                                                <td>
                                                    <SeatingLabel :value="row" />
                                                </td>
                                                <td>{{ row.seats }}</td>
                                                <td>{{ row.split }}</td>
                                                <td class="text-end">
                                                    <NavButton
                                                        type="light"
                                                        icon="mdi mdi-pencil"
                                                        title="Reihe bearbeiten"
                                                        force-icon
                                                        force-no-text
                                                        @click="editRow(row)"
                                                    />
                                                    <NavButton
                                                        type="danger"
                                                        icon="mdi mdi-delete"
                                                        title="Reihe löschen"
                                                        force-icon
                                                        force-no-text
                                                        @click="deleteRow(row)"
                                                    />
                                                </td>
                                            </tr>
                                        </template>
                                    </DatasetItem>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div
                        class="d-flex flex-md-row flex-column justify-content-between align-items-center border-top pt-2"
                    >
                        <DatasetInfo class="mb-2 mb-md-0" />
                        <DatasetPager />
                    </div>
                </Dataset>
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import { Dataset, DatasetItem, DatasetSearch } from 'vue-dataset'
import DatasetInfo from '../../../components/Ui/dataset/DatasetInfo.vue'
import DatasetPager from '../../../components/Ui/dataset/DatasetPager.vue'
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SeatingLabel from '../../../components/LocationEditor/SeatingLabel.vue'

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * Editierbarer Gottesdienstort mit den vom Formular beschriebenen Feldern.
 *
 * @typedef {{
 *   id: number | string | null,
 *   name: string,
 *   city_id: number | string | null,
 *   default_time: string | null,
 *   alternate_location_id: number | string | null,
 *   at_text: string | null,
 *   general_location_name: string | null,
 *   instructions: string | null
 * }} EditableLocation
 */

export default {
    name: 'LocationEditor',
    components: {
        SeatingLabel,
        NavButton,
        SaveButton,
        FormTextarea,
        LocationSelect,
        FormSelectize,
        FormInput,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
        Dataset,
        DatasetItem,
        DatasetInfo,
        DatasetPager,
        DatasetSearch,
    },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        location: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        alternateLocations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        activeTab: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        seatingRows: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        /** @type {EditableLocation} */
        const myLocation = /** @type {EditableLocation} */ (/** @type {unknown} */ (this.location))
        if (typeof myLocation.default_time === 'string')
            myLocation.default_time = myLocation.default_time.substr(0, 5)

        const mySeatingRows = /** @type {any[]} */ (this.seatingRows).map((row) => ({
            ...row,
            sectionTitle: row.seating_section.title,
        }))

        return {
            myLocation,
            mySeatingRows,
        }
    },
    methods: {
        saveLocation() {
            this.myLocation.alternate_location_id = this.myLocation.alternate_location_id
                ? String(this.myLocation.alternate_location_id)
                : ''
            if (this.myLocation.id) {
                this.$inertia.patch(route('location.update', [this.myLocation.id]), this.myLocation)
            } else {
                this.$inertia.post(route('location.store'), this.myLocation)
            }
        },
        addSection() {},
        /**
         * Öffnet den Editor für den gewählten Sitzplanbereich.
         *
         * @param {{ id: number | string }} section Zu bearbeitender Bereich.
         * @returns {void}
         */
        editSection(section) {
            this.$inertia.get(route('seatingSection.edit', [section.id]))
        },
        /**
         * Löscht den gewählten Sitzplanbereich nach Rückfrage.
         *
         * @param {{ id: number | string }} section Zu löschender Bereich.
         * @returns {void}
         */
        deleteSection(section) {
            if (!confirm('Willst du diesen Bereich wirklich aus dem Sitzplan löschen?')) return
            this.$inertia.delete(route('seatingSection.destroy', [section.id]))
        },
        addRow() {
            this.$inertia.get(route('seatingRow.create', [this.myLocation.id]))
        },
        /**
         * Öffnet den Editor für die gewählte Sitzreihe.
         *
         * @param {{ id: number | string }} row Zu bearbeitende Reihe.
         * @returns {void}
         */
        editRow(row) {
            this.$inertia.get(route('seatingRow.edit', [row.id]))
        },
        /**
         * Löscht die gewählte Sitzreihe nach Rückfrage.
         *
         * @param {{ id: number | string }} row Zu löschende Reihe.
         * @returns {void}
         */
        deleteRow(row) {
            if (!confirm('Willst du diese Reihe wirklich aus dem Sitzplan löschen?')) return
            this.$inertia.delete(route('seatingRow.destroy', [row.id]))
        },
    },
}
</script>

<style scoped>
.seating-section-title,
.seating-row-title {
    font-size: 1em;
    font-weight: normal;
}

.seating-section-buttons {
    display: none;
}

td:hover .seating-section-buttons {
    display: block;
}
</style>
