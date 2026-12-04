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
    <InertiaHead title="Sitzungen eines Benutzerkontos" />
    <main
        class="container py-4"
        data-testid="admin-sessions-page"
    >
        <h1>Aktive Sitzungen von {{ user.name }}</h1>
        <p>
            Als Super-Administrator:in kannst du einzelne Sitzungen dieses Kontos beenden oder alle
            gleichzeitig widerrufen.
        </p>
        <SessionsPanel
            :sessions="sessions"
            :supported="supported"
            :max-concurrent="maxConcurrent"
            route-name="admin.user.sessions.destroy"
            all-route-name="admin.user.sessions.destroy-all"
            all-label="Alle Sitzungen des Kontos beenden"
        />
        <p class="mt-4">
            <a
                :href="route('user.edit', [user.id])"
                data-testid="back-to-user"
                >Zurück zur Benutzerverwaltung</a
            >
        </p>
    </main>
</template>

<script>
import { Head } from '@inertiajs/vue3'
import SessionsPanel from '@/components/Profile/SessionsPanel.vue'

/**
 * @typedef {{ id: string, startedAt: string | null, lastActivity: string, label: string, current: boolean }} SessionEntry
 */

/** Registriert Inertias Head-Komponente unter einem nicht reservierten Namen. */
const InertiaHead = { ...Head, name: 'Head' }

/** Stellt die Sitzungsverwaltung für ein fremdes Benutzerkonto bereit. */
export default {
    name: 'AdminUserSessions',
    components: { InertiaHead, SessionsPanel },
    props: {
        user: {
            /** @type {import('vue').PropType<{ id: number | string, name: string }>} */
            type: Object,
            required: true,
        },
        sessions: {
            /** @type {import('vue').PropType<SessionEntry[]>} */
            type: Array,
            default: function defaultSessions() {
                return []
            },
        },
        supported: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        maxConcurrent: {
            /** @type {import('vue').PropType<number>} */
            type: Number,
            default: 3,
        },
    },
}
</script>
