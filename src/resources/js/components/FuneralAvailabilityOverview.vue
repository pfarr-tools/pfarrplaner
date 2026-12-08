<template>
    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th scope="col">Pfarrer:in</th>
                    <th scope="col">Status</th>
                    <th scope="col">Zeitfenster</th>
                    <th scope="col">Hinweise</th>
                    <th scope="col"><span class="visually-hidden">Auswahl</span></th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="member in members"
                    :key="member.id"
                    :class="{ 'text-muted': !member.available }"
                >
                    <td><FuneralContactDetails :person="member" /></td>
                    <td>{{ statusLabel(member.status) }}</td>
                    <td>{{ timeWindowLabel(member.time_windows) }}</td>
                    <td>{{ reasonLabel(member.reasons) }}</td>
                    <td>
                        <button
                            type="button"
                            class="btn btn-primary btn-sm"
                            :aria-label="`${member.name} als zuständige Pfarrer:in übernehmen`"
                            @click="$emit('select', member)"
                        >
                            Übernehmen
                        </button>
                    </td>
                </tr>
                <tr v-if="!members.length">
                    <td
                        colspan="5"
                        class="text-muted"
                    >
                        Keine Poolmitglieder vorhanden.
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<script>
import FuneralContactDetails from './FuneralContactDetails.vue'

/**
 * Einheitliche Poolmaster:innen-Übersicht für den Wizard und ServiceEditor.
 *
 * @typedef {{id: number, name: string, phone?: string|null, email?: string|null, status: string, available: boolean, reasons: AvailabilityReason[], time_windows: {morning: boolean, local_standard: boolean, afternoon: boolean}}} AvailabilityMember
 * @typedef {'absence'|'existing_service'|'manual_unavailability'} AvailabilityReason
 * @typedef {'morning'|'local_standard'|'afternoon'} AvailabilityPeriod
 */
export default {
    name: 'FuneralAvailabilityOverview',
    components: { FuneralContactDetails },
    props: {
        members: {
            /** @type {import('vue').PropType<AvailabilityMember[]>} */
            type: Array,
            required: true,
        },
    },
    emits: ['select'],
    methods: {
        /**
         * Übersetzt den Verfügbarkeitsstatus.
         *
         * @param {string} status Maschinenlesbarer Status.
         * @returns {string} Deutsche Statusangabe.
         */
        statusLabel(status) {
            return (
                {
                    available: 'Verfügbar',
                    limited: 'Eingeschränkt verfügbar',
                    unavailable: 'Nicht verfügbar',
                }[status] ?? 'Status unbekannt'
            )
        },
        /**
         * Formatiert die verfügbaren Zeitfenster.
         *
         * @param {AvailabilityMember['time_windows']} windows Zeitfensterwerte.
         * @returns {string} Verfügbare Kategorien.
         */
        timeWindowLabel(windows) {
            /** @type {Record<string, string>} */
            const labels = {
                morning: 'Vormittag',
                local_standard: 'Örtlich übliche Zeit',
                afternoon: 'Nachmittag',
            }
            const active = Object.entries(windows ?? {})
                .filter(([, available]) => available)
                .map(([key]) => labels[key])
                .filter(Boolean)
            return active.length ? active.join(', ') : 'Keine'
        },
        /**
         * Übersetzt Einschränkungsgründe ohne Abwesenheitsdetails.
         *
         * @param {string[]} reasons Interne Gründe.
         * @returns {string} Lesbare Gründe.
         */
        reasonLabel(reasons) {
            /** @type {Record<string, string>} */
            const labels = {
                absence: 'Abwesenheit',
                existing_service: 'Bereits ein Gottesdienst',
                manual_unavailability: 'Manuell nicht verfügbar',
            }
            return (reasons ?? []).map((reason) => labels[reason] ?? reason).join(', ')
        },
    },
}
</script>
