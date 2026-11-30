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
    <admin-layout title="HTML-Code für Veranstaltungswerbung erstellen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="HTML-Code für Veranstaltungswerbung erstellen"
                @click="renderReport"
            />
        </template>
        <div class="row">
            <div class="col-md-6">
                <h3>Veranstaltungen</h3>
                <FormSelectize
                    v-model="myForm.cities"
                    name="cities"
                    label="Kirchengemeinden"
                    required
                    aria-required="true"
                    :options="cities"
                    multiple
                />
                <FormSelectize
                    v-model="myForm.eventClass"
                    name="eventClass"
                    label="Veranstaltungarten"
                    :options="[
                        { id: '*', name: 'Alle Veranstaltungen' },
                        { id: 'service', name: 'Nur Gottesdienste' },
                        { id: 'baptismalService', name: 'Nur Taufgottesdienste' },
                        { id: 'eucharist', name: 'Nur Abendmahlsgottesdienste' },
                        { id: 'baptism', name: 'Nur Gottesdienste mit Taufen' },
                        { id: 'wedding', name: 'Nur Trauungen' },
                        { id: 'funerals', name: 'Nur Beerdigungen' },
                        { id: 'event', name: 'Nur andere Veranstaltungen' },
                    ]"
                />
                <FormInput
                    v-model="myForm.adChannelCode"
                    name="adChannelCode"
                    label="Nur aktiv auf folgendem Werbekanal beworbene Veranstaltungen anzeigen"
                />
                <LocationSelect
                    v-model="myForm.locations"
                    name="locations"
                    label="Auf folgende Veranstaltungsorte begrenzen"
                    placeholder="Leer lassen für alle Veranstaltungsorte"
                    :locations="locations"
                    multiple
                    use-input
                />
                <TagSelect
                    v-model="myForm.tags"
                    name="tags"
                    label="Auf folgende Stichworte begrenzen"
                    return="id"
                    :tags="tags"
                />

                <hr class="my-3" />
                <h3>Weitere Filter</h3>
                <div class="row">
                    <div class="col-md-6">
                        <FormInput
                            v-model="myForm.maxDays"
                            name="maxDays"
                            label="Anzahl der angezeigten Tage"
                            type="number"
                            placeholder="Leer lassen für unbegrenzte Anzahl"
                        />
                    </div>
                    <div class="col-md-6">
                        <FormInput
                            v-model="myForm.limit"
                            name="limit"
                            label="Maximale Anzahl der angezeigten Veranstaltungen"
                            type="number"
                            placeholder="Leer lassen für unbegrenzte Anzahl"
                        />
                    </div>
                </div>

                <hr class="my-3" />
                <h3>Ausgabe</h3>
                <FormSelectize
                    v-model="myForm.template"
                    name="template"
                    label="Vorlage"
                    required
                    aria-required="true"
                    :settings="myTemplateSelectSettings"
                />
                <FormInput
                    v-model="myForm['cors-origin']"
                    name="cors-origin"
                    label="Aufrufende Website"
                    required
                    aria-required="true"
                    placeholder="z.B. https://www.tailfingen-evangelisch.de"
                />

                <div
                    v-if="selectedTemplate && undefined !== selectedTemplate.fields"
                    :key="selectedTemplate.id"
                >
                    <hr class="my-3" />
                    <h3>Weitere Einstellungen</h3>
                    <div
                        v-for="(field, fieldKey) in selectedTemplate.fields"
                        :key="fieldKey"
                    >
                        <FormInput
                            v-if="['text', 'number', 'password'].includes(field.type)"
                            :model-value="myForm.options[fieldKey] ?? null"
                            :name="'options[' + fieldKey + ']'"
                            :label="field.label"
                            :type="field.type"
                            @update:model-value="myForm.options[fieldKey] = $event"
                        />
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div
                    v-if="myRenderedCode.url && myForm['cors-origin']"
                    :key="myRenderedCode.url"
                >
                    <FormTextarea
                        v-model="myRenderedCode.html"
                        label="HTML-Code zum Kopieren"
                        :rows="20"
                    />
                    <NavButton
                        type="light"
                        icon="mdi mdi-content-copy"
                        force-icon
                        title="In die Zwischenablage kopieren"
                        @click="copyToClipboard"
                    >
                        Kopieren
                    </NavButton>
                </div>
                <div
                    v-else
                    class="alert alert-warning"
                >
                    Es wurde noch kein Code zum Kopieren erstellt.
                    <b v-if="!myForm['cors-origin']"
                        >Das Feld "Aufrufende Website" muss dazu zwingend ausgefüllt werden.</b
                    >
                </div>
            </div>
        </div>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import LocationSelect from '../../../components/Ui/elements/LocationSelect.vue'
import TagSelect from '../../../components/Ui/elements/TagSelect.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import __ from 'lodash'

export default {
    name: 'Setup',
    components: {
        NavButton,
        FormTextarea,
        TagSelect,
        LocationSelect,
        FormInput,
        FormSelectize,
        SaveButton,
    },
    props: {
        cities: {
            /** @type {import('vue').PropType<Array<{ id: number; homepage?: string }>>} */
            type: Array,
            required: true,
        },
        locations: {
            /** @type {import('vue').PropType<Array<{ id: number }>>} */
            type: Array,
            required: true,
        },
        layouts: {
            /** @type {import('vue').PropType<Record<string, { id: string; name: string; templates: Record<string, { name: string; fields?: Array<{ type: string; label: string }> }> }>>} */
            type: Object,
            required: true,
        },
        tags: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const myTemplates = []
        const myLayouts = []

        for (const layoutKey in this.layouts) {
            const layout = this.layouts[layoutKey]
            if (!layout) continue
            myLayouts.push({ id: layout.id, name: layout.name })
            for (const templateKey in layout.templates) {
                const template = layout.templates[templateKey]
                if (!template) continue
                myTemplates.push({
                    id: layout.id + '.' + templateKey,
                    layout: layout.id,
                    layoutName: layout.name,
                    ...template,
                })
            }
        }

        const firstCity = this.cities[0]
        const firstTemplate = myTemplates[0]
        return {
            myForm: {
                cities: firstCity ? [firstCity.id] : [],
                eventClass: '*',
                adChannelCode: '',
                locations: [],
                tags: [],
                maxDays: 8,
                limit: null,
                template: firstTemplate ? firstTemplate.id : null,
                'cors-origin': /** @type {string | null} */ (null),
                options: /** @type {Record<string, string | number>} */ ({}),
            },
            myTemplates,
            myTemplateSelectSettings: {
                options: myTemplates,
                searchField: ['name', 'layoutName'],
                valueField: 'id',
                labelField: 'name',
                optgroupField: 'layout',
                optgroupLabelField: 'name',
                optgroupValueField: 'id',
                optgroups: myLayouts,
            },
            myRenderedCode: {
                url: '',
                html: '',
                randomId: '',
            },
        }
    },
    computed: {
        selectedTemplate() {
            if (!this.myForm.template) return null
            return this.myTemplates.filter((item) => item.id === this.myForm.template)[0] || null
        },
    },
    watch: {
        myForm: {
            deep: true,
            handler: function (_newVal) {
                if (this.myForm['cors-origin']) this.doRender(this)
            },
        },
        'myForm.cities': {
            handler: function (newVal) {
                this.setCORSUrl(newVal)
                this.$forceUpdate()
            },
        },
    },
    created() {
        this.setCORSUrl()
        if (this.myForm['cors-origin']) this.renderReport()
    },
    methods: {
        doRender: __.debounce(function (component) {
            component.renderReport()
        }, 1000),
        /**
         * Rendert den Web-Builder-Code und übernimmt das Ergebnis.
         *
         * @returns {void}
         */
        renderReport() {
            const api = /** @type {import('../../Inputs/Types/PageTypes').ApiComponent} */ (
                /** @type {unknown} */ (this)
            ).$api()

            api.post(route('reports.render', { report: 'embedWebBuilder' }), this.myForm).then(
                (response) => {
                    this.myRenderedCode = response.data
                },
            )
        },
        setCORSUrl(_newVal = null) {
            if (!this.myForm['cors-origin']) this.myForm['cors-origin'] = this.findFirstUrl()
            this.$forceUpdate()
        },
        findFirstUrl() {
            let found = ''
            this.cities.forEach((city) => {
                //console.log(city.id, (Object.values(this.myForm.cities).map(item => String(item)).includes(String(city.id))), city.homepage);
                if (
                    Object.values(this.myForm.cities)
                        .map((item) => String(item))
                        .includes(String(city.id)) &&
                    city.homepage
                ) {
                    if ('' === found) found = city.homepage
                }
            })
            return found
        },
        copyToClipboard() {
            const cb = navigator.clipboard
            cb.writeText(this.myRenderedCode.html).then((_result) => {})
        },
    },
}
</script>

<style scoped></style>
