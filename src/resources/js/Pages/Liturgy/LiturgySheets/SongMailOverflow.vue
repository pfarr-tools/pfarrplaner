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
    <admin-layout title="Als E-Mail versenden">
        <template #navbar-left>
            <NavButton
                type="primary"
                icon="mdi mdi-email-arrow-right-outline"
                title="Nachricht erstellen"
                @click="sendMail"
            >
                Nachricht erstellen
            </NavButton>
        </template>
        <div class="alert alert-warning">
            Der Text deiner Nachricht ist zu lang, um automatisch an Outlook übergeben zu werden.
            Klicke auf "Nachricht erstellen", um den Text in die Zwischenanlage zu kopieren und eine
            leere Nachricht zu öffnen. Du kannst den Text anschließend mit Strg+V dort einfügen.
        </div>
        <FormTextarea
            v-model="myBody"
            label="E-Mailtext"
        />
    </admin-layout>
</template>

<script>
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'

/**
 * Ziggy akzeptiert für Routen mit einem einzigen Parameter auch einen
 * Skalarwert; die globale Typdeklaration ist enger als die Laufzeit-API.
 */
const routeWithScalar =
    /** @type {(name: string, parameters?: Record<string, unknown> | readonly unknown[] | string | number) => string} */ (
        /** @type {unknown} */ (route)
    )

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

export default {
    name: 'SongMailOverflow',
    components: { NavButton, FormTextarea },
    props: {
        body: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        subject: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        recipients: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
    },
    data() {
        return {
            myBody: this.body,
        }
    },
    methods: {
        sendMail() {
            const cb = navigator.clipboard
            cb.writeText(this.myBody ?? '')
            window.location.href =
                'mailto:' + this.recipients.join(',') + '?subject=' + this.subject
            this.$inertia.get(
                routeWithScalar(
                    'liturgy.editor',
                    /** @type {string | number} */ (this.service['slug']),
                ),
            )
        },
    },
}
</script>

<style scoped></style>
