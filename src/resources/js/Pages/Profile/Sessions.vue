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
    <InertiaHead title="Meine Sitzungen" />
    <main
        class="container py-4"
        data-testid="profile-sessions-page"
    >
        <h1>Meine Sitzungen</h1>
        <p>
            Hier siehst du, von welchen Geräten aus du aktuell angemeldet bist. Beende Sitzungen,
            die du nicht erkennst oder nicht mehr nutzt.
        </p>
        <SessionsPanel
            :sessions="sessions"
            :supported="supported"
            :max-concurrent="maxConcurrent"
            route-name="user.sessions.destroy"
            all-route-name="user.sessions.destroy-all"
        />
        <p class="mt-4">
            <a
                :href="route('user.profile', { tab: 'security' })"
                data-testid="back-to-profile"
                >Zurück zum Profil</a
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

/** Stellt die Sitzungsverwaltung für die angemeldete Person bereit. */
export default {
    name: 'ProfileSessions',
    components: { InertiaHead, SessionsPanel },
    props: {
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
