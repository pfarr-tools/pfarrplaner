<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  - @version git: $Id$
  -->

<template>
    <admin-layout title="OAuth-Clients und Integrationen">
        <Card>
            <CardHeader>OAuth-Clients und Integrationen</CardHeader>
            <CardBody>
                <p>
                    Hier verwaltest du eigene OAuth-Clients für delegierte Zugriffe und – mit
                    Administratorrechten – organisationseigene Dienstkonten. Alle Zugriffe sind
                    ausschließlich lesend und benötigen explizite Lesescopes.
                </p>
                <div
                    v-if="plainSecret"
                    class="alert alert-warning"
                    role="alert"
                >
                    <strong>Client-Secret einmalig:</strong>
                    <pre data-testid="oauth-plain-secret">{{ plainSecret }}</pre>
                    Kopiere das Secret jetzt an einen sicheren Ort; es wird nicht erneut angezeigt.
                </div>

                <h3>Eigene OAuth-Clients</h3>
                <table
                    v-if="personalClients.length"
                    class="table table-striped"
                >
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Client-ID</th>
                            <th>Methode</th>
                            <th>Scopes</th>
                            <th>Status</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="client in personalClients"
                            :key="client.id"
                        >
                            <td>{{ client.name }}</td>
                            <td>
                                <code>{{ client.client_id }}</code>
                            </td>
                            <td>{{ client.auth_method }}</td>
                            <td>{{ formatScopes(client.scopes) }}</td>
                            <td>{{ client.active ? 'Aktiv' : 'Widerrufen' }}</td>
                            <td class="text-end">
                                <button
                                    v-if="client.auth_method !== 'none'"
                                    class="btn btn-sm btn-outline-secondary me-1"
                                    title="Secret rotieren"
                                    @click="rotateSecret(client)"
                                >
                                    Secret rotieren
                                </button>
                                <button
                                    class="btn btn-sm btn-danger"
                                    title="Client widerrufen"
                                    @click="removeClient(client)"
                                >
                                    Widerrufen
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else>Noch keine eigenen OAuth-Clients vorhanden.</p>

                <h3 class="mt-4">Organisationsbezogene Integrationen</h3>
                <table
                    v-if="organizationClients.length"
                    class="table table-striped"
                >
                    <thead>
                        <tr>
                            <th>Organisation</th>
                            <th>Name</th>
                            <th>Client-ID</th>
                            <th>Scopes</th>
                            <th>Status</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="client in organizationClients"
                            :key="client.id"
                        >
                            <td>{{ client.organization_name }}</td>
                            <td>{{ client.name }}</td>
                            <td>
                                <code>{{ client.client_id }}</code>
                            </td>
                            <td>{{ formatScopes(client.scopes) }}</td>
                            <td>{{ client.active ? 'Aktiv' : 'Widerrufen' }}</td>
                            <td class="text-end">
                                <button
                                    class="btn btn-sm btn-outline-secondary me-1"
                                    title="Secret rotieren"
                                    @click="rotateSecret(client)"
                                >
                                    Secret rotieren
                                </button>
                                <button
                                    class="btn btn-sm btn-danger"
                                    title="Client widerrufen"
                                    @click="removeClient(client)"
                                >
                                    Widerrufen
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else>Keine verwaltbaren organisationsbezogenen Integrationen vorhanden.</p>

                <h3 class="mt-4">Neuen Client anlegen</h3>
                <FormInput
                    v-model="form.name"
                    label="Bezeichnung"
                    name="clientName"
                />
                <div class="mb-3">
                    <label
                        class="form-label"
                        for="clientType"
                    >
                        Client-Typ
                    </label>
                    <select
                        id="clientType"
                        v-model="form.client_type"
                        class="form-select"
                    >
                        <option value="public">Öffentlich (Authorization Code mit PKCE)</option>
                        <option value="confidential">Vertraulich (mit Client-Secret)</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label
                        class="form-label"
                        for="redirectUris"
                    >
                        Redirect-URIs (eine pro Zeile, nur HTTPS oder lokale Loopback-Adresse)
                    </label>
                    <textarea
                        id="redirectUris"
                        v-model="form.redirect_uris"
                        class="form-control"
                        rows="3"
                    />
                </div>
                <div
                    v-if="organizations.length"
                    class="mb-3"
                >
                    <label
                        class="form-label"
                        for="organizationId"
                    >
                        Organisation (nur für Client-Credentials-Dienstkonten)
                    </label>
                    <select
                        id="organizationId"
                        v-model="form.organization_id"
                        class="form-select"
                    >
                        <option value="">Keine – persönlicher Client</option>
                        <option
                            v-for="organization in organizations"
                            :key="organization.id"
                            :value="organization.id"
                        >
                            {{ organization.name }}
                        </option>
                    </select>
                </div>
                <div class="mb-3">
                    <fieldset>
                        <legend>Lesescopes</legend>
                        <div
                            v-for="(description, scope) in availableScopes"
                            :key="scope"
                            class="form-check"
                        >
                            <input
                                :id="`client-scope-${scope}`"
                                v-model="form.scopes"
                                class="form-check-input"
                                type="checkbox"
                                :value="scope"
                            />
                            <label
                                class="form-check-label"
                                :for="`client-scope-${scope}`"
                            >
                                <code>{{ scope }}</code
                                >: {{ description }}
                            </label>
                        </div>
                    </fieldset>
                </div>
                <button
                    class="btn btn-success"
                    type="button"
                    @click="createClient"
                >
                    Client anlegen
                </button>

                <h3 class="mt-4">Erteilte OAuth-Zugriffe</h3>
                <table
                    v-if="grants.length"
                    class="table table-striped"
                >
                    <thead>
                        <tr>
                            <th>Client</th>
                            <th>Scopes</th>
                            <th>Gültig bis</th>
                            <th>Status</th>
                            <th />
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="grant in grants"
                            :key="grant.id"
                        >
                            <td>{{ grant.client_name }}</td>
                            <td>{{ formatScopes(grant.scopes) }}</td>
                            <td>{{ moment(grant.expires_at).locale('de').format('LLLL') }}</td>
                            <td>{{ grant.revoked_at ? 'Widerrufen' : 'Aktiv' }}</td>
                            <td class="text-end">
                                <button
                                    v-if="!grant.revoked_at"
                                    class="btn btn-sm btn-danger"
                                    title="Zugriff widerrufen"
                                    @click="revokeGrant(grant)"
                                >
                                    Widerrufen
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else>Keine erteilten OAuth-Zugriffe vorhanden.</p>
                <p>
                    <a :href="route('tokens.index')">Zurück zu den persönlichen API-Tokens</a>
                </p>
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
 * OAuth-Client aus den Inertia-Props.
 *
 * @typedef {{ id: number, client_id: string, name: string, organization_name: string | null, auth_method: string, scopes: string[], active: boolean, [key: string]: unknown }} OAuthClientEntry
 */

/**
 * Erteilter OAuth-Zugriff.
 *
 * @typedef {{ id: number, client_name: string, scopes: string[], expires_at: string, revoked_at: string | null, [key: string]: unknown }} OAuthGrantEntry
 */

/**
 * Verwaltbare Organisation.
 *
 * @typedef {{ id: number, name: string, type: string }} ManageableOrganization
 */

export default {
    name: 'Integrations',
    components: { FormInput, CardHeader, CardBody, Card },
    props: {
        personalClients: {
            /** @type { import('vue').PropType<OAuthClientEntry[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        organizationClients: {
            /** @type { import('vue').PropType<OAuthClientEntry[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        organizations: {
            /** @type { import('vue').PropType<ManageableOrganization[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        grants: {
            /** @type { import('vue').PropType<OAuthGrantEntry[]> } */
            type: Array,
            /** Liefert eine leere Liste als Standardwert. */
            default: () => [],
        },
        availableScopes: {
            /** @type { import('vue').PropType<Record<string, string>> } */
            type: Object,
            /** Liefert eine leere Zuordnung als Standardwert. */
            default: () => ({}),
        },
        plainSecret: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
    },
    data() {
        return {
            form: {
                name: '',
                client_type: 'confidential',
                redirect_uris: '',
                organization_id: '',
                scopes: ['calendars:read'],
            },
        }
    },
    methods: {
        /**
         * Legt einen neuen OAuth-Client an.
         *
         * @returns {void}
         */
        createClient() {
            const payload = {
                name: this.form.name,
                client_type: this.form.client_type,
                redirect_uris: this.form.redirect_uris,
                scopes: this.form.scopes,
                organization_id: this.form.organization_id || null,
            }
            this.$inertia.post(route('oauth.clients.store'), payload, { preserveState: false })
        },
        /**
         * Formatiert eine möglicherweise fehlende oder beschädigte Scope-Liste sicher.
         *
         * @param {unknown} scopes Gespeicherte Scopes.
         * @returns {string} Kommagetrennte Scope-Liste oder leerer Text.
         */
        formatScopes(scopes) {
            if (!Array.isArray(scopes)) return ''
            return scopes.filter((scope) => typeof scope === 'string').join(', ')
        },
        /**
         * Rotiert das Secret eines Clients nach Rückfrage.
         *
         * @param {OAuthClientEntry} client Zielclient.
         * @returns {void}
         */
        rotateSecret(client) {
            if (
                !confirm(
                    'Soll das Client-Secret rotiert werden? Bisherige Tokens werden widerrufen.',
                )
            )
                return
            this.$inertia.post(
                route('oauth.clients.rotate-secret', { oauthClient: client.id }),
                {},
                { preserveState: false },
            )
        },
        /**
         * Widerruft einen Client und alle zugehörigen Tokens.
         *
         * @param {OAuthClientEntry} client Zielclient.
         * @returns {void}
         */
        removeClient(client) {
            if (!confirm('Soll dieser Client einschließlich aller Tokens widerrufen werden?'))
                return
            this.$inertia.delete(route('oauth.clients.destroy', { oauthClient: client.id }))
        },
        /**
         * Widerruft einen erteilten OAuth-Zugriff.
         *
         * @param {OAuthGrantEntry} grant Zielzugriff.
         * @returns {void}
         */
        revokeGrant(grant) {
            if (!confirm('Soll dieser Zugriff widerrufen werden?')) return
            this.$inertia.delete(route('oauth.clients.revoke-grant', { accessToken: grant.id }))
        },
    },
}
</script>

<style scoped></style>
