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
    <section
        class="sessions-panel"
        aria-labelledby="sessions-panel-title"
    >
        <h2 id="sessions-panel-title">Aktive Sitzungen</h2>
        <p
            v-if="!supported"
            class="alert alert-info"
            role="status"
        >
            Sitzungen können nur aufgelistet und einzeln beendet werden, wenn der
            Datenbank-Sessiontreiber verwendet wird.
        </p>
        <p>
            Dieses Konto kann bis zu {{ maxConcurrent }} Sitzungen gleichzeitig nutzen. Beim Beenden
            einer Sitzung wird deren Anmeldung sofort ungültig.
        </p>

        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th scope="col">Gerät</th>
                        <th scope="col">Beginn</th>
                        <th scope="col">Letzte Aktivität</th>
                        <th scope="col">Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="session in sessions"
                        :key="session.id"
                        :data-testid="`session-${session.id}`"
                    >
                        <td>{{ session.label }}</td>
                        <td>{{ formatDate(session.startedAt) }}</td>
                        <td>{{ formatDate(session.lastActivity) }}</td>
                        <td>
                            <span
                                v-if="session.current"
                                class="badge bg-primary"
                                data-testid="current-session"
                                >Diese Sitzung</span
                            >
                            <button
                                v-else
                                type="button"
                                class="btn btn-outline-danger btn-sm"
                                :disabled="busy"
                                :data-testid="`end-session-${session.id}`"
                                @click="endSession(session)"
                            >
                                Beenden
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <button
            v-if="hasOtherSessions"
            type="button"
            class="btn btn-outline-danger"
            data-testid="end-other-sessions"
            :disabled="busy"
            @click="endAll"
        >
            {{ allLabel }}
        </button>

        <p
            v-if="error"
            class="alert alert-danger mt-3"
            role="alert"
            data-testid="sessions-error"
        >
            {{ error }}
        </p>
    </section>
</template>

<script>
/**
 * @typedef {{ id: string, startedAt: string | null, lastActivity: string, label: string, current: boolean }} SessionEntry
 */

/**
 * Zeigt aktive Sitzungen und erlaubt deren gezielten Widerruf.
 *
 * Rohdaten wie IP-Adressen oder vollständige User-Agent-Zeichenketten werden
 * weder als Prop übergeben noch angezeigt.
 */
export default {
    name: 'SessionsPanel',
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
            default: true,
        },
        maxConcurrent: {
            /** @type {import('vue').PropType<number>} */
            type: Number,
            default: 3,
        },
        routeName: {
            /** @type {import('vue').PropType<string>} */
            type: String,
            required: true,
        },
        allRouteName: {
            /** @type {import('vue').PropType<string>} */
            type: String,
            required: true,
        },
        allLabel: {
            /** @type {import('vue').PropType<string>} */
            type: String,
            default: 'Alle anderen Sitzungen beenden',
        },
    },
    /** Hält den Zustand laufender Widerrufanfragen lokal. */
    data() {
        return {
            busy: false,
            error: '',
        }
    },
    /** Zeigt den Sammelwiderruf nur bei vorhandenen fremden Sitzungen an. */
    computed: {
        /**
         * Gibt an, ob mindestens eine fremde Sitzung vorhanden ist.
         *
         * @returns {boolean} Ob es mindestens eine fremde Sitzung gibt.
         */
        hasOtherSessions() {
            return this.sessions.some((session) => !session.current)
        },
    },
    methods: {
        /**
         * Formatiert einen UTC-Zeitstempel in der Anzeigezeitzone Europe/Berlin.
         *
         * @param {string | null} value ISO-8601-Zeitstempel aus der Antwort.
         * @returns {string} Lesbare Ortszeit oder ein leerer Text.
         */
        formatDate(value) {
            if (!value) return ''
            const date = new Date(value)
            if (Number.isNaN(date.getTime())) return ''

            return new Intl.DateTimeFormat('de-DE', {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Europe/Berlin',
            }).format(date)
        },
        /**
         * Beendet eine einzelne fremde Sitzung des aktuellen Kontos.
         *
         * @param {SessionEntry} session Zu beendende Sitzung.
         * @returns {void}
         */
        endSession(session) {
            if (session.current || this.busy) return
            this.busy = true
            this.error = ''
            const panel = this
            this.$inertia.post(
                window.route(this.routeName, [session.id]),
                {},
                {
                    onError: function handleError() {
                        panel.error = 'Die Sitzung konnte nicht beendet werden.'
                    },
                    onFinish: function handleFinish() {
                        panel.busy = false
                    },
                },
            )
        },
        /**
         * Beendet alle Sitzungen des Kontos außer der aktuellen.
         *
         * @returns {void}
         */
        endAll() {
            if (this.busy) return
            this.busy = true
            this.error = ''
            const panel = this
            this.$inertia.post(
                window.route(this.allRouteName),
                {},
                {
                    onError: function handleError() {
                        panel.error = 'Die Sitzungen konnten nicht beendet werden.'
                    },
                    onFinish: function handleFinish() {
                        panel.busy = false
                    },
                },
            )
        },
    },
}
</script>
