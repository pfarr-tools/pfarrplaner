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
    <div class="liturgy-item-sermon-editor">
        <FormInput
            id="sermonEditorTitle"
            v-model="editedElement.title"
            label="Titel im Ablaufplan"
        />
        <div v-if="myService.sermon === null">
            <p>
                Für diesen Gottesdienst ist noch keine Predigt angelegt. Hier kannst du eine
                bestehende Predigt auswählen oder eine neue anlegen.
            </p>
            <FormSelectize
                v-if="injectedLists.sermons.length > 0"
                :options="injectedLists.sermons"
                id-key="id"
                title-key="title"
                label="Bestehende Predigt auswählen"
                :settings="sermonSelectizeSettings"
                @input="setSermon($event)"
            />
            <inertia-link
                :href="route('service.sermon.editor', { service: myService.slug })"
                class="btn btn-success"
                title="Hier klicken, um die Predigt jetzt anzulegen"
                @click.stop=""
            >
                Neue Predigt anlegen
            </inertia-link>
        </div>
        <div v-else>
            <label>Predigt</label>
            <div class="p-2">
                <inertia-link
                    :href="route('sermon.editor', { sermon: myService.sermon.id })"
                    title="Hier klicken, um die Predigt zu bearbeiten"
                    @click.stop=""
                >
                    {{ myService.sermon.title
                    }}<span v-if="myService.sermon.subtitle"
                        >: {{ myService.sermon.subtitle }}</span
                    >
                </inertia-link>
                <button
                    class="btn btn-sm btn-light ms-1"
                    title="Verknüpfung mit dieser Predigt aufheben"
                    @click="setSermon(null)"
                >
                    <span class="mdi mdi-link-off" />
                </button>
                <div
                    v-if="myService.sermon.reference"
                    class="text-sm text-muted"
                >
                    {{ myService.sermon.reference }}
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
const axios = window.axios

/**
 * Ablaufelement mit garantiert gesetztem Titel für die Formularbindung.
 *
 * @typedef {import('../Types/LiturgyEditorTypes').LiturgyItem & { title: string | null }} EditableLiturgyItem
 */

export default {
    name: 'SermonEditor',
    components: { FormInput, FormSelectize },
    inject: ['lists'],
    props: {
        element: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').LiturgyItem>} */
            type: Object,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<import('../Types/LiturgyEditorTypes').Service>} */
            type: Object,
            required: true,
        },
        agendaMode: {
            type: Boolean,
            default: false,
        },
    },
    data() {
        const e = /** @type {EditableLiturgyItem} */ (/** @type {unknown} */ (this.element))
        return {
            editedElement: e,
            myService: this.service,
            sermonSelectizeSettings: {
                searchField: ['title'],
                render: {
                    option: function (
                        /** @type {import('../Types/LiturgyEditorTypes').Sermon} */ item,
                        /** @type {(value: string | number | undefined) => string} */ escape,
                    ) {
                        let t =
                            '<div>' +
                            escape(item.title) +
                            (item.subtitle ? ': ' + escape(item.subtitle) : '')
                        if (item.reference)
                            t +=
                                '<div class="text-sm text-muted">' +
                                escape(item.reference) +
                                '</div>'
                        t += '</div>'
                        return t
                    },
                },
            },
        }
    },
    computed: {
        /**
         * Gibt die vom übergeordneten Editor bereitgestellten Auswahllisten zurück.
         *
         * @returns {import('../Types/LiturgyEditorTypes').InjectedLists} Die Auswahllisten.
         */
        injectedLists() {
            const ctx =
                /** @type {{ lists: import('../Types/LiturgyEditorTypes').InjectedLists }} */ (
                    /** @type {unknown} */ (this)
                )
            return ctx.lists
        },
    },
    methods: {
        /**
         * Speichert die Änderungen am Ablaufelement.
         *
         * @returns {void}
         */
        save: function () {
            this.$inertia.patch(
                route('liturgy.item.update', {
                    service: this.service.id,
                    block: this.element.liturgy_block_id,
                    item: this.element.id,
                }),
                /** @type {import('@inertiajs/core').RequestPayload} */ (
                    /** @type {unknown} */ (this.element)
                ),
                { preserveState: false },
            )
        },
        /**
         * Verknüpft eine Predigt mit dem Gottesdienst oder löst die Verknüpfung.
         *
         * @param {number | null} e ID der Predigt oder null zum Lösen der Verknüpfung.
         * @returns {void}
         */
        setSermon(e) {
            if (e === null || e === undefined) {
                delete this.myService.sermon_id
            } else {
                this.myService.sermon_id = e
            }
            axios.patch(route('service.setsermon', [this.myService.slug]), {
                sermon_id: e ?? null,
            })
            if (e) {
                this.injectedLists.sermons.forEach((sermon) => {
                    if (sermon.id === e) this.myService.sermon = sermon
                })
            } else {
                this.myService.sermon = null
            }
        },
    },
}
</script>

<style scoped>
.liturgy-item-freetext-editor {
    padding: 5px;
}
</style>
