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
    <Modal
        title="Liturgischen Text einfügen"
        close-button-label="Einfügen"
        min-height="50vh"
        @cancel="$emit('input', '')"
        @close="$emit('input', myText)"
    >
        <div class="row">
            <div class="col-sm-6">
                <div v-if="injectedLists.texts.length > 0">
                    <FormSelectize
                        :key="injectedLists.texts.length"
                        v-model="selectedText"
                        label="Textbaustein"
                        :options="injectedLists.texts"
                        title-key="title"
                        :settings="selectizeSettings"
                    />
                </div>

                <FormGroup
                    v-if="myUnfilteredText.includes('[bestattung:')"
                    id="replacementFuneral"
                    v-slot="field"
                    input-id="replacementFuneralInput"
                    label="Platzhalter ersetzen für Beerdigung"
                >
                    <select
                        :id="field.fieldId"
                        v-model="replacementFuneral"
                        class="form-control"
                        :aria-describedby="field.describedBy || undefined"
                    >
                        <option
                            v-for="funeral in service.funerals"
                            :key="funeral.id"
                            :value="funeral.id"
                        >
                            {{ funeral.buried_name }}
                        </option>
                    </select>
                </FormGroup>
                <FormGroup
                    v-if="myUnfilteredText.includes('[taufe:')"
                    id="replacementBaptism"
                    v-slot="field"
                    input-id="replacementBaptismInput"
                    label="Platzhalter ersetzen für Taufe"
                >
                    <select
                        :id="field.fieldId"
                        v-model="replacementBaptism"
                        class="form-control"
                        :aria-describedby="field.describedBy || undefined"
                    >
                        <option
                            v-for="baptism in service.baptisms"
                            :key="baptism.id"
                            :value="baptism.id"
                        >
                            {{ baptism.candidate_name }}
                        </option>
                    </select>
                </FormGroup>
                <FormGroup
                    v-if="myUnfilteredText.includes('[trauung:')"
                    id="replacementWedding"
                    v-slot="field"
                    input-id="replacementWeddingInput"
                    label="Platzhalter ersetzen für Trauung"
                >
                    <select
                        :id="field.fieldId"
                        v-model="replacementWedding"
                        class="form-control"
                        :aria-describedby="field.describedBy || undefined"
                    >
                        <option
                            v-for="wedding in service.weddings"
                            :key="wedding.id"
                            :value="wedding.id"
                        >
                            {{ wedding.spouse1_name }} &amp; {{ wedding.spouse2_name }}
                        </option>
                    </select>
                </FormGroup>
            </div>
            <div class="col-sm-6">
                <div v-if="selectedText">
                    <RichText :html="myText" />
                </div>
            </div>
        </div>
    </Modal>
</template>

<script>
import Modal from '../../../Ui/modals/Modal.vue'
import RichText from '@/components/Ui/elements/RichText.vue'
import FormSelectize from '../../../Ui/forms/FormSelectize.vue'
import FormGroup from '../../../Ui/forms/FormGroup.vue'
import { PronounSetFactory } from '../../../../libraries/PronounSets/PronounSetFactory'
import RelativeDate from '@pfarr.tools/relative-date'
import { NameService } from '../../../../libraries/NameService'

export default {
    name: 'InsertLiturgicTextDialog',
    components: { FormGroup, FormSelectize, Modal, RichText },
    inject: ['lists'],
    props: {
        service: {
            /** @type {import('vue').PropType<import('../../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
    },
    emits: ['input'],
    data() {
        return {
            selectedText: '',
            replacementBaptism: this.service.baptisms[0]?.id ?? null,
            replacementFuneral: this.service.funerals[0]?.id ?? null,
            replacementWedding: this.service.weddings[0]?.id ?? null,
            selectizeSettings: {
                searchField: ['title', 'source', 'data'],
                render: {
                    option: function (
                        /** @type {import('../../Types/LiturgyEditorTypes').LiturgicalText} */ item,
                        /** @type {(value: string | undefined) => string} */ escape,
                    ) {
                        let t = '<div>' + escape(item.title)
                        if (item.source)
                            t +=
                                '<div class="text-sm text-muted">' +
                                '<span class="mdi mdi-book"></span> ' +
                                escape(item.source).replaceAll('\n', '<br />') +
                                '</div>'
                        return t + '</div>'
                    },
                },
            },
        }
    },
    computed: {
        /**
         * Gibt die vom übergeordneten Editor bereitgestellten Auswahllisten zurück.
         *
         * @returns {import('../../Types/LiturgyEditorTypes').InjectedLists} Die Auswahllisten.
         */
        injectedLists() {
            const ctx =
                /** @type {{ lists: import('../../Types/LiturgyEditorTypes').InjectedLists }} */ (
                    /** @type {unknown} */ (this)
                )
            return ctx.lists
        },
        /**
         * Gibt den ausgewählten Text ohne Platzhalterersetzung zurück.
         *
         * @returns {string} Der ausgewählte Text.
         */
        myUnfilteredText() {
            if (isNaN(Number(this.selectedText))) return ''
            const t = this.injectedLists.texts.filter(
                (item) => Number(item.id) === Number(this.selectedText),
            )
            if (!t) return ''
            if (!t[0]) return ''
            return t[0].text || ''
        },
        /**
         * Gibt den ausgewählten Text mit ersetzten Platzhaltern zurück.
         *
         * @returns {string} Der aufbereitete Text.
         */
        myText() {
            return this.replaceMarkers(this.myUnfilteredText)
        },
    },
    methods: {
        /**
         * Ersetzt die Platzhalter des Textes durch die Daten der ausgewählten Personen.
         *
         * @param {string} text Text mit Platzhaltern.
         * @returns {string} Text mit ersetzten Platzhaltern.
         */
        replaceMarkers(text) {
            if (!text) return ''
            let dataset = /** @type {Record<string, string | null>} */ ({})

            // wedding
            if (this.replacementWedding && text.includes('[trauung:')) {
                const wedding = this.service.weddings.find(
                    (item) => String(item.id) === String(this.replacementWedding),
                )
                if (wedding) {
                    const name1 = new NameService(wedding.spouse1_name)
                    const name2 = new NameService(wedding.spouse2_name)

                    const pronounset1 = PronounSetFactory.get(wedding.pronoun_set1)
                    const pronounset2 = PronounSetFactory.get(wedding.pronoun_set2)

                    dataset = {
                        'trauung:person1:vorname': name1.first,
                        'trauung:person1:nachname': name1.last,
                        'trauung::person1:name': name1.name,
                        'trauung:person2:vorname': name2.first,
                        'trauung:person2:nachname': name2.last,
                        'trauung::person2:name': name2.name,
                        ...pronounset1.replacementSet('trauung:person1'),
                        ...pronounset2.replacementSet('trauung:person2'),
                    }
                }
            }

            // funeral
            if (this.replacementFuneral && text.includes('[bestattung:')) {
                const funeral = this.service.funerals.find(
                    (item) => String(item.id) === String(this.replacementFuneral),
                )
                if (funeral) {
                    const nameSet = new NameService(
                        funeral.buried_name,
                        /** @type {null} */ (/** @type {unknown} */ (funeral.spoken_name || null)),
                    )

                    const pronounset1 = PronounSetFactory.get(funeral.pronoun_set)

                    dataset = {
                        'bestattung:vorname': nameSet.first,
                        'bestattung:nachname': nameSet.last,
                        'bestattung:name': nameSet.name,
                        'bestattung:todesdatum': funeral.dod
                            ? moment(funeral.dod).format('DD.MM.YYYY')
                            : null,
                        'bestattung:todesdatum:relativ': funeral.dod
                            ? RelativeDate(moment(funeral.dod), moment(this.service.date))
                            : null,
                        'bestattung:geburtsdatum': funeral.dob
                            ? moment(funeral.dob).format('DD.MM.YYYY')
                            : null,
                        ...pronounset1.replacementSet('bestattung'),
                    }
                }
            }

            // baptism
            if (this.replacementBaptism && text.includes('[taufe:')) {
                const baptism = this.service.baptisms.find(
                    (item) => String(item.id) === String(this.replacementBaptism),
                )
                if (baptism) {
                    const nameSet = new NameService(baptism.candidate_name)

                    const pronounset1 = PronounSetFactory.get(baptism.pronoun_set)

                    dataset = {
                        'taufe:vorname': nameSet.first,
                        'taufe:nachname': nameSet.last,
                        'taufe:name': nameSet.name,
                        ...pronounset1.replacementSet('taufe'),
                    }
                }
            }

            // do replace
            for (const key in dataset) {
                if (dataset[key] !== null && dataset[key] !== undefined)
                    text = text.replaceAll('[' + key + ']', dataset[key])
            }

            return text
        },
    },
}
</script>

<style scoped></style>
