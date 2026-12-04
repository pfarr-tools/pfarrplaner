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
            locationData.name
                ? locationData.name + ' bearbeiten'
                : 'Kirche / Gottesdienstort bearbeiten'
        "
    >
        <template #navbar-left>
            <SaveButton @click="saveLocation" />
            <NavButton
                v-if="locationData.id"
                title="Bereich hinzufügen"
                class="ms-1"
                type="success"
                icon="mdi mdi-plus"
            >
                Bereich hinzufügen
            </NavButton>
            <NavButton
                v-if="locationData.id"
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
                    :model-value="locationData.name ?? null"
                    name="name"
                    label="Name"
                    @update:model-value="locationData.name = $event"
                />
                <FormInput
                    :model-value="locationData.default_time ?? null"
                    name="default_time"
                    label="Gottesdienst um"
                    @update:model-value="locationData.default_time = $event"
                />
                <LocationSelect
                    v-model="locationData.alternate_location_id"
                    name="alternate_location_id"
                    label="Wenn parallel Kindergottesdienst stattfindet, dann normalerweise hier"
                    :locations="Object.values(alternateLocations)"
                />
                <FormInput
                    :model-value="locationData.at_text ?? null"
                    name="at_text"
                    label="Ortsangabe, wenn ein Gottesdienst hier stattfindet"
                    @update:model-value="locationData.at_text = $event"
                />
                <FormInput
                    :model-value="locationData.general_location_name ?? null"
                    name="general_location_name"
                    label="Allgemeine Ortsangabe"
                    placeholder="z.B. in Tailfingen"
                    @update:model-value="locationData.general_location_name = $event"
                />
                <FormTextarea
                    v-model="locationData.instructions"
                    name="instructions"
                    label="'Wichtige Informationen für Besucher"
                />
            </Tab>
            <Tab
                id="seating"
                :active-tab="activeTab"
            >
                <Dataset
                    v-slot="{}"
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
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SeatingLabel from '../../../components/LocationEditor/SeatingLabel.vue'

/**
 * @typedef {Object} LocationData
 * @property {string | number} [id] Kennung des Ortes.
 * @property {string} [name] Name des Ortes.
 * @property {string} [default_time] Standard-Gottesdienstzeit.
 * @property {string | number} [alternate_location_id] Alternativer Ort.
 * @property {string} [at_text] Ortsangabe im Gottesdienst.
 * @property {string} [general_location_name] Allgemeine Ortsangabe.
 * @property {string} [instructions] Hinweise für Besucher.
 */

export default {
    name: 'LocationEditor',
    components: {
        SeatingLabel,
        NavButton,
        SaveButton,
        FormTextarea,
        LocationSelect,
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
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        location: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
        alternateLocations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        activeTab: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        seatingRows: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
    },
    data() {
        const locationData = /** @type {LocationData} */ ({ ...this.location })
        if (locationData.default_time)
            locationData.default_time = locationData.default_time.slice(0, 5)

        /**
         * @typedef {Object} SeatingSection
         * @property {string} title Bezeichnung des Bereichs.
         */

        /**
         * @typedef {Object} SeatingRow
         * @property {SeatingSection} [seating_section] Zugehöriger Sitzplanbereich.
         * @property {string} [sectionTitle] Bezeichnung des Bereichs für die Anzeige.
         */

        /** @type {Record<string, SeatingRow>} */
        const mySeatingRows = {}
        const seatingRows = /** @type {SeatingRow[]} */ (this.seatingRows)
        for (const rowKey in seatingRows) {
            const row = seatingRows[rowKey]
            if (!row) continue
            mySeatingRows[rowKey] = {
                ...row,
                sectionTitle: row.seating_section?.title || '',
            }
        }

        return {
            locationData,
            mySeatingRows,
        }
    },
    methods: {
        saveLocation() {
            this.locationData.alternate_location_id = this.locationData.alternate_location_id
                ? String(this.locationData.alternate_location_id)
                : ''
            if (this.locationData.id) {
                this.$inertia.patch(
                    route('admin.location.update', [this.locationData.id]),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.locationData)
                    ),
                )
            } else {
                this.$inertia.post(
                    route('admin.locations.store'),
                    /** @type {import('@inertiajs/core').RequestPayload} */ (
                        /** @type {unknown} */ (this.locationData)
                    ),
                )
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
            this.$inertia.get(route('seatingRow.create', [this.locationData.id]))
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
