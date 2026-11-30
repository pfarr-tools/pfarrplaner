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
    <admin-layout title="Trauung hinzufügen">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                :disabled="
                    !(
                        wedding.city &&
                        wedding.location &&
                        wedding.date &&
                        wedding.spouse1_name &&
                        wedding.spouse2_name
                    )
                "
                @click.prevent="createWedding"
            >
                Erstellen
            </button>
        </template>
        <FormGroup label="Datum">
            <date-picker
                v-model="wedding.date"
                :config="myDatePickerConfig"
            />
        </FormGroup>
        <FormSelectize
            v-model="wedding.city"
            :options="cities"
            name="city"
            id-key="id"
            title-key="name"
            label="Kirchengemeinde"
        />
        <LocationSelect
            v-model="wedding.location"
            :locations="locations"
            name="location"
            label="Ort"
            @set-location="setLocation"
        />
        <FormInput
            v-model="wedding.spouse1_name"
            label="1. Ehepartner:in"
            placeholder="Nachname, Vorname"
            name="spouse1_name"
        />
        <FormInput
            v-model="wedding.spouse2_name"
            label="2. Ehepartner:in"
            placeholder="Nachname, Vorname"
            name="spouse2_name"
        />
        <FormGroup :label="labels.pastor">
            <PeopleSelect
                v-model="wedding.pastor"
                :people="people"
                :city="{ id: wedding.city }"
            />
        </FormGroup>
    </admin-layout>
</template>

<script>
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import LocationSelect from '../../components/Ui/elements/LocationSelect.vue'
import FormInput from '../../components/Ui/forms/FormInput.vue'
import PeopleSelect from '../../components/Ui/elements/PeopleSelect.vue'

export default {
    name: 'WeddingWizard',
    components: { PeopleSelect, FormInput, LocationSelect, FormGroup, FormSelectize },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        people: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            /** Liefert ein leeres Objekt als Standardwert. */
            default: () => ({}),
        },
    },
    data() {
        return {
            myDatePickerConfig: {
                format: 'DD.MM.YYYY HH:mm',
                locale: 'de',
            },
            wedding: {
                date: null,
                city: null,
                location: /** @type {number | null} */ (null),
                spouse1_name: null,
                spouse2_name: null,
                pastor: [this.user['id']],
            },
        }
    },
    computed: {
        /**
         * Liefert die Beschriftungen aus den Inertia-Seiten-Props.
         *
         * @returns {import('../Inputs/Types/PageTypes').PageLabels} Beschriftungen.
         */
        labels() {
            const pageProps = /** @type {import('../Inputs/Types/PageTypes').PageProps} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return pageProps.labels
        },
    },
    methods: {
        /**
         * Übernimmt die ausgewählte Gemeinde.
         *
         * @param {number} e Orts-ID.
         * @returns {void}
         */
        setLocation(e) {
            this.wedding.location = e
        },
        /**
         * Sendet die erfassten Angaben zur Trauung an den Wizard-Endpunkt.
         *
         * @returns {void}
         */
        createWedding() {
            this.$inertia.post(
                route('weddings.wizard.save'),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.wedding)
                ),
            )
        },
    },
}
</script>

<style scoped></style>
