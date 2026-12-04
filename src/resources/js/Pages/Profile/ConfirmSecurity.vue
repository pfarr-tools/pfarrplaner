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
    <InertiaHead title="Identität bestätigen" />
    <main
        class="container py-4"
        data-testid="confirm-security-page"
    >
        <h1>Identität bestätigen</h1>
        <p v-if="!twoFactorEnabled">
            Für sicherheitsrelevante Änderungen ist eine erneute Anmeldung erforderlich. Bitte
            beende die Sitzung und melde dich mit deinem üblichen Anmeldeweg erneut an.
        </p>
        <template v-else>
            <p>
                Bestätige deine Identität mit einem aktuellen Code aus deiner Authenticator-App oder
                einem unbenutzten Recovery-Code.
            </p>
            <form @submit.prevent="confirm">
                <label
                    class="form-label"
                    for="security-confirmation-code"
                    >Sicherheitscode</label
                >
                <input
                    id="security-confirmation-code"
                    v-model="code"
                    class="form-control mb-3"
                    name="code"
                    type="text"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="128"
                    required
                />
                <button
                    type="submit"
                    class="btn btn-primary"
                    data-testid="submit-security-confirmation"
                    :disabled="busy"
                >
                    Identität bestätigen
                </button>
            </form>
        </template>
        <p
            v-if="error"
            class="alert alert-danger mt-3"
            role="alert"
            data-testid="security-confirmation-error"
        >
            {{ error }}
        </p>
    </main>
</template>

<script>
import { Head } from '@inertiajs/vue3'

/** Registriert Inertias Head-Komponente unter einem nicht reservierten Namen. */
const InertiaHead = { ...Head, name: 'Head' }

/**
 * Ermöglicht die erneute Faktorprüfung vor sicherheitsrelevanten Änderungen.
 *
 * Der Code wird nur an den Bestätigungsendpunkt gesendet und nicht im
 * Seitenstatus oder in Logs dauerhaft abgelegt.
 */
export default {
    name: 'ConfirmSecurity',
    components: { InertiaHead },
    props: {
        twoFactorEnabled: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
    },
    /** Hält den eingegebenen Code ausschließlich im flüchtigen Komponentenzustand. */
    data() {
        return {
            code: '',
            busy: false,
            error: '',
        }
    },
    methods: {
        /**
         * Sendet den einmaligen Code zur Bestätigung an die Anwendung.
         *
         * @returns {void}
         */
        confirm() {
            if (this.busy || !this.code) return
            this.busy = true
            this.error = ''
            const page = this
            this.$inertia.post(
                window.route('security.confirm.store'),
                { code: this.code },
                {
                    onError: function handleError() {
                        page.error = 'Der Sicherheitscode ist ungültig oder nicht mehr verfügbar.'
                    },
                    onFinish: function handleFinish() {
                        page.code = ''
                        page.busy = false
                    },
                },
            )
        },
    },
}
</script>
