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
    <section style="height: 100vh">
        <div class="container-fluid h-custom">
            <div class="row d-flex justify-content-center align-items-center h-100">
                <div class="col-md-9 col-lg-6 col-xl-5">
                    <img
                        src="/img/logo/pfarrplaner.svg"
                        class="img-fluid d-none d-md-inline"
                        alt="Pfarrplaner"
                    />
                </div>
                <div class="col-md-8 col-lg-6 col-xl-4 offset-xl-1">
                    <h1 class="ps-0 pl-0 ms-0 ms-0 mb-4">
                        {{ layout.appName }}
                    </h1>
                    <p>
                        Diese Demoversion wird aus anonymisierten Daten einer realen Installation
                        genutzt und bietet dadurch Einblicke in die Verwendung des Dienstes. Ein
                        Passwort ist nicht erforderlich. Bitte wähle den gewünschten Benutzer
                        einfach unten aus.
                    </p>
                    <form
                        id="loginForm"
                        method="POST"
                        novalidate
                        @submit.prevent.stop="submit"
                    >
                        <FormCsrfToken />
                        <!-- Email input -->
                        <FormGroup label="E-Mailadresse">
                            <select
                                id="demoUsers"
                                v-model="form.email"
                                name="email"
                                class="form-control"
                                aria-describedby="demoUsersHelp"
                            >
                                <option
                                    v-for="user in demoUsers"
                                    :key="user.email"
                                    :value="user.email"
                                >
                                    {{ user.title ? user.title + ' ' : '' }}{{ user.name }} ({{
                                        user.email
                                    }})
                                </option>
                            </select>
                            <small
                                id="demoUsersHelp"
                                class="form-text text-muted"
                                >Wähle den gewünschten Demo-Benutzer aus.</small
                            >
                        </FormGroup>
                        <div
                            :key="attempts"
                            class="text-end text-lg-start mt-4 pt-2"
                        >
                            <button
                                type="submit"
                                class="btn btn-primary btn-lg"
                                :disabled="loggingIn"
                                style="padding-left: 2.5rem; padding-right: 2.5rem"
                            >
                                Anmelden
                            </button>
                        </div>
                    </form>
                    <DonationNotice class="mt-4 pt-3 border-top" />
                </div>
            </div>
        </div>
        <div
            class="d-flex flex-column flex-md-row text-center text-md-start justify-content-between py-4 px-4 px-xl-5 bg-primary"
        >
            <!-- Copyright -->
            <div class="text-white mb-3 mb-md-0">
                Copyright © <b>Pfarrplaner</b>. All rights reserved.
            </div>
            <!-- Copyright -->

            <!-- Right -->
            <div>
                <a
                    class="me-2 me-2 text-white"
                    :href="route('what.is')"
                    >Was ist der Pfarrplaner?</a
                >
                <a
                    href="https://pfarr.tools"
                    class="text-white"
                >
                    <i class="fa fa-wrench" /> pfarr.tools
                </a>
            </div>
            <!-- Right -->
        </div>
    </section>
</template>

<script>
import FormCsrfToken from '../../components/Ui/forms/FormCsrfToken.vue'
import FormGroup from '../../components/Ui/forms/FormGroup.vue'
import DonationNotice from '../../components/Ui/DonationNotice.vue'

/** @typedef {{ email: string, name: string, title?: string }} DemoUser */
/** @typedef {{ email: string, remember: boolean, _token?: string }} DemoLoginForm */

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

export default {
    name: 'Login',
    components: { DonationNotice, FormCsrfToken, FormGroup },
    props: {
        users: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        const users = /** @type {DemoUser[]} */ (this.users || [])
        return {
            csrf: null,
            dev: this.$page.props.dev,
            attempts: 0,
            loggingIn: false,
            form: /** @type {DemoLoginForm} */ ({
                email: users[0]?.email || '',
                remember: false,
            }),
        }
    },
    computed: {
        /**
         * Liefert die für die Anmeldung auswählbaren Demo-Benutzer.
         *
         * @returns {DemoUser[]} Liste der Demo-Benutzer.
         */
        demoUsers() {
            return /** @type {DemoUser[]} */ (this.users || [])
        },
        layout() {
            return this.$page.props
        },
    },
    methods: {
        /**
         * Holt ein frisches CSRF-Token und meldet den gewählten Demo-Benutzer an.
         *
         * @returns {void}
         */
        submit() {
            if (this.loggingIn) return
            this.loggingIn = true
            window.axios.get(route('csrf.keepalive')).then((response) => {
                this.form._token = response.data.token
                this.$inertia.post(
                    route('login.demo'),
                    { email: this.form.email, _token: this.form._token },
                    { preserveState: false },
                )
            })
        },
    },
}
</script>

<style scoped>
.divider:after,
.divider:before {
    content: '';
    flex: 1;
    height: 1px;
    background: #eee;
}

.h-custom {
    height: calc(100% - 73px);
}

@media (max-width: 450px) {
    .h-custom {
        height: 100%;
    }
}
</style>
