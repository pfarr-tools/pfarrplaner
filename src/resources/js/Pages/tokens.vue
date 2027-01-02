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
                <p>
                    Persönliche Tokens mit Lesescopes sind für die externe GraphQL-API bestimmt.
                    <a :href="route('oauth.clients.index')"
                        >OAuth-Clients und Organisationen verwalten</a
                    >
                </p>
                <table
                    v-if="tokens"
                    class="table table-striped"
                >
                    <thead>
                        <tr>
                            <th>Bezeichnung</th>
                            <th>Scopes</th>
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
                            <td>{{ formatAbilities(listedToken.abilities) }}</td>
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
                <div class="mb-3">
                    <label class="form-label">Verwendungszweck</label>
                    <div class="form-check">
                        <input
                            id="token-type-graphql"
                            v-model="tokenType"
                            class="form-check-input"
                            type="radio"
                            value="graphql"
                        />
                        <label
                            class="form-check-label"
                            for="token-type-graphql"
                        >
                            GraphQL-Lesetoken mit ausgewählten Lesescopes
                        </label>
                    </div>
                    <div class="form-check">
                        <input
                            id="token-type-general"
                            v-model="tokenType"
                            class="form-check-input"
                            type="radio"
                            value="general"
                        />
                        <label
                            class="form-check-label"
                            for="token-type-general"
                        >
                            Allgemeines API-Token (Wildcard, zum Beispiel für CalDAV)
                        </label>
                    </div>
                </div>
                <div
                    v-if="tokenType === 'graphql'"
                    class="mb-3"
                >
                    <fieldset>
                        <legend>Lesescopes für die externe GraphQL-API</legend>
                        <div
                            v-for="(description, scope) in availableScopes"
                            :key="scope"
                            class="form-check"
                        >
                            <input
                                :id="`scope-${scope}`"
                                v-model="selectedScopes"
                                class="form-check-input"
                                type="checkbox"
                                :value="scope"
                            />
                            <label
                                class="form-check-label"
                                :for="`scope-${scope}`"
                            >
                                <code>{{ scope }}</code
                                >: {{ description }}
                            </label>
                        </div>
                    </fieldset>
                </div>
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
 * @typedef {{ id: number, name: string, abilities?: string[], created_at: string, [key: string]: unknown }} ApiToken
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
        availableScopes: {
            /** @type { import('vue').PropType<Record<string, string>> } */
            type: Object,
            /** Liefert die Standard-Lesescopes. */
            default: () => ({
                'calendars:read': 'Kalendereinträge lesen',
                'services:read': 'Gottesdienste lesen',
                'places:read': 'Orte lesen',
                'organizations:read': 'Organisationen lesen',
                'documents:read': 'Dokumente lesen',
            }),
        },
    },
    data() {
        return {
            newTokenTitle: '',
            tokenType: 'graphql',
            selectedScopes: ['calendars:read'],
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
        /**
         * Legt ein neues persönliches Token mit den gewählten Lesescopes an.
         *
         * @returns {void}
         */
        addToken() {
            this.$inertia.post(
                route('tokens.create'),
                {
                    title: this.newTokenTitle,
                    token_type: this.tokenType,
                    scopes: this.tokenType === 'graphql' ? this.selectedScopes : [],
                },
                { preserveState: false },
            )
        },
        /**
         * Formatiert die gespeicherten Fähigkeiten eines Tokens für die Übersicht.
         *
         * @param {string[] | undefined} abilities Gespeicherte Fähigkeiten.
         * @returns {string} Lesbare Scope-Liste.
         */
        formatAbilities(abilities) {
            if (!Array.isArray(abilities) || abilities.length === 0) {
                return 'Alle Fähigkeiten (nicht für GraphQL)'
            }
            if (abilities.includes('*')) {
                return 'Alle Fähigkeiten (nicht für GraphQL)'
            }
            return abilities.join(', ')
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
