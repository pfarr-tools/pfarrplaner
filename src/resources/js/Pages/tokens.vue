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
    <admin-layout title="Tokens verwalten">
        <Card>
            <CardHeader>API-Tokens verwalten</CardHeader>
            <CardBody>
                <table
                    v-if="tokens"
                    class="table table-striped"
                >
                    <thead>
                        <tr>
                            <th>Bezeichnung</th>
                            <th>Angelegt</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(listedToken, key) in listedTokens"
                            :key="key"
                        >
                            <td>{{ listedToken.name }}</td>
                            <td>
                                {{ moment(listedToken.created_at).locale('de').format('LLLL') }}
                            </td>
                            <td class="text-end">
                                <button
                                    class="btn btn-sm btn-danger"
                                    title="Token löschen"
                                    @click.prevent="deleteToken(listedToken)"
                                >
                                    <span class="mdi mdi-delete" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <div v-if="newToken">
                    <hr />
                    <h3>Neues Token "{{ newToken.accessToken.name }}" hinzugefügt.</h3>
                    <p>
                        Das folgende Token wird einmalig hier angezeigt. Bitte kopiere den Inhalt an
                        einen sicheren Ort:
                    </p>
                    <pre>{{ newToken.plainTextToken }}</pre>
                </div>
                <hr />
                <h3>Neues Token hinzufügen</h3>
                <FormInput
                    v-model="newTokenTitle"
                    label="Bezeichnung"
                    name="newTokenTitle"
                />
                <button
                    class="btn btn-success"
                    title="Token hinzufügen"
                    @click.prevent="addToken"
                >
                    Neues Token anlegen
                </button>
            </CardBody>
        </Card>
    </admin-layout>
</template>

<script>
import Card from '../components/Ui/cards/card.vue'
import CardBody from '../components/Ui/cards/cardBody.vue'
import CardHeader from '../components/Ui/cards/cardHeader.vue'
import FormInput from '../components/Ui/forms/FormInput.vue'

/**
 * Gespeicherter API-Token aus den Inertia-Props.
 *
 * @typedef {{ id: number, name: string, created_at: string, [key: string]: unknown }} ApiToken
 */

/**
 * Antwort nach dem Anlegen eines Tokens.
 *
 * @typedef {{ accessToken: ApiToken, plainTextToken: string }} NewTokenResponse
 */

export default {
    name: 'Tokens',
    components: { FormInput, CardHeader, CardBody, Card },
    props: {
        tokens: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        token: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            newTokenTitle: '',
        }
    },
    computed: {
        /**
         * Gibt die gespeicherten Tokens in ihrer konkreten Struktur zurück.
         *
         * @returns {ApiToken[]} Liste der gespeicherten Tokens.
         */
        listedTokens() {
            return /** @type {ApiToken[]} */ (/** @type {unknown} */ (this.tokens))
        },
        /**
         * Gibt die Antwort des zuletzt angelegten Tokens zurück.
         *
         * @returns {NewTokenResponse | null} Neu angelegter Token oder null.
         */
        newToken() {
            const token = this.token
            return token ? /** @type {NewTokenResponse} */ (/** @type {unknown} */ (token)) : null
        },
    },
    methods: {
        addToken() {
            this.$inertia.post(route('tokens.create', { title: this.newTokenTitle }))
        },
        /**
         * Löscht einen API-Token nach einer Rückfrage.
         *
         * @param {ApiToken} token Zu löschender Token.
         * @returns {void}
         */
        deleteToken(token) {
            if (!confirm('Willst du diesen Zugangsschlüssel wirklich löschen?')) return
            this.$inertia.delete(route('tokens.destroy', { token: token.id }))
        },
    },
}
</script>

<style scoped></style>
