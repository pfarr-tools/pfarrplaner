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
    <main class="container py-4">
        <h1>Zugriff für {{ clientName }} freigeben?</h1>
        <p>
            Die Anwendung <strong>{{ clientName }}</strong> möchte ausschließlich lesend auf
            Pfarrplaner zugreifen. Die Freigabe gilt nur für die hier angezeigten Scopes und
            innerhalb Ihrer eigenen Berechtigungen.
        </p>
        <ul>
            <li
                v-for="scope in scopes"
                :key="scope.value"
            >
                <code>{{ scope.value }}</code
                >: {{ scope.description }}
            </li>
        </ul>
        <form method="post">
            <input
                type="hidden"
                name="_token"
                :value="csrfToken"
            />
            <input
                type="hidden"
                name="client_id"
                :value="clientId"
            />
            <input
                type="hidden"
                name="redirect_uri"
                :value="redirectUri"
            />
            <input
                type="hidden"
                name="response_type"
                value="code"
            />
            <input
                type="hidden"
                name="scope"
                :value="scopeString"
            />
            <input
                type="hidden"
                name="state"
                :value="state ?? ''"
            />
            <input
                type="hidden"
                name="code_challenge"
                :value="codeChallenge"
            />
            <input
                type="hidden"
                name="code_challenge_method"
                :value="codeChallengeMethod"
            />
            <button
                class="btn btn-primary me-2"
                type="submit"
                name="decision"
                value="approve"
            >
                Lesenden Zugriff erlauben
            </button>
            <button
                class="btn btn-outline-secondary"
                type="submit"
                name="decision"
                value="deny"
            >
                Ablehnen
            </button>
        </form>
    </main>
</template>

<script>
export default {
    name: 'OAuthAuthorize',
    props: {
        clientId: {
            /** @type { import('vue').PropType<string> } */
            type: String,
            required: true,
        },
        clientName: {
            /** @type { import('vue').PropType<string> } */
            type: String,
            required: true,
        },
        redirectUri: {
            /** @type { import('vue').PropType<string> } */
            type: String,
            required: true,
        },
        scopes: {
            /** @type { import('vue').PropType<Array<{ value: string, description: string }>> } */
            type: Array,
            required: true,
        },
        state: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        codeChallenge: {
            /** @type { import('vue').PropType<string> } */
            type: String,
            required: true,
        },
        codeChallengeMethod: {
            /** @type { import('vue').PropType<string> } */
            type: String,
            required: true,
        },
    },
    computed: {
        /**
         * Liefert die angefragten Scopes als leerzeichengetrennte Zeichenkette.
         *
         * @returns {string} Scope-Zeichenkette für das Formular.
         */
        scopeString() {
            return this.scopes.map((scope) => scope.value).join(' ')
        },
        /**
         * Liest das CSRF-Token aus dem Meta-Tag der Anwendung.
         *
         * @returns {string} CSRF-Token oder leerer Text.
         */
        csrfToken() {
            const meta = document.querySelector('meta[name="csrf-token"]')
            return meta ? meta.getAttribute('content') || '' : ''
        },
    },
}
</script>

<style scoped></style>
