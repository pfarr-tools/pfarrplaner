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
    <div class="active-broadcast">
        <div class="alert alert-light">
            <b>Aktiver Stream:</b>
            <div v-if="service">
                {{ service.titleText }}<br />
                {{ moment(service.date).locale('de').format('LL') }}, {{ service.timeText }}<br />
                {{ service.locationText }}
            </div>
            <div v-else>
                <i>Kein Gottesdienststream</i><br />
                {{ snippet.title }}<br />
                {{ moment(snippet.scheduledStartTime).locale('de').format('LLL') }}
            </div>
        </div>
        <button
            class="btn btn-danger"
            @click="$emit('wrong')"
        >
            Ist das der falsche Stream?
        </button>
        <hr />
        <CheckedProcessItem
            :check="true"
            positive="Korrekter Streamingschlüssel"
        />
        <CheckedProcessItem
            :check="Math.abs(moment().diff(moment(snippet.scheduledStartTime), 'minutes')) <= 15"
            positive="Startzeit weicht um 15 Minuten oder weniger ab"
        >
            <template #negative>
                <span v-if="moment().diff(moment(snippet.scheduledStartTime), 'minutes') < 0">
                    Dieser Stream soll laut den hinterlegten Angaben erst
                    {{ moment(snippet.scheduledStartTime).locale('de').fromNow() }}
                    starten.
                </span>
                <span v-else>
                    Dieser Stream sollte laut den hinterlegten Angaben bereits
                    {{ moment(snippet.scheduledStartTime).locale('de').fromNow() }}
                    starten.
                </span>
                <button
                    class="btn btn-danger"
                    @click="$emit('wrong')"
                >
                    Ist das vielleicht der falsche Stream?
                </button>
            </template>
        </CheckedProcessItem>
        <div v-if="service">
            <CheckedProcessItem
                :check="
                    moment(snippet.scheduledStartTime).locale('de').format('LL') ==
                    moment(service.date).locale('de').format('LL')
                "
                positive="Datum in Pfarrplaner und YouTube stimmt überein"
            >
                <template #negative>
                    Pfarrplaner und YouTube scheinen unterschiedliche Daten für diesen Gottesdienst
                    zu haben.
                    <button
                        class="btn btn-danger"
                        @click="$emit('wrong')"
                    >
                        Ist das vielleicht der falsche Stream?
                    </button>
                    <br />
                    Du kannst auch versuchen, dieses Problem zu beheben, indem du den Stream noch
                    einmal neu aktivierst.
                    <button
                        class="btn btn-success"
                        @click="reactivateService"
                    >
                        Problem beheben
                    </button>
                </template>
            </CheckedProcessItem>
            <CheckedProcessItem
                v-if="service.city.youtube_auto_startstop"
                :check="contentDetails.enableAutoStart"
                positive="Auto-Start aktiviert"
            >
                <template #negative>
                    Auto-Start ist nicht aktiviert!<br />
                    <button
                        class="btn btn-success"
                        @click="reactivateService"
                    >
                        Problem beheben
                    </button>
                </template>
            </CheckedProcessItem>
            <CheckedProcessItem
                v-if="service.city.youtube_auto_startstop"
                :check="contentDetails.enableAutoStop"
                positive="Auto-Stop aktiviert"
            >
                <template #negative>
                    Auto-Stop ist nicht aktiviert!<br />
                    <button
                        class="btn btn-success"
                        @click="reactivateService"
                    >
                        Problem beheben
                    </button>
                </template>
            </CheckedProcessItem>
        </div>
        <div v-else>
            <CheckedProcessItem
                :check="false"
                color-negative="#f5d403"
                icon-negative="mdi mdi-alert"
            >
                <template #negative>
                    Dieser Stream wurde nicht über den Pfarrplaner angelegt und ist auch keinem
                    Gottesdienst zugeordnet. Eventuell handelt es sich um eine besondere
                    Veranstaltung. Wenn nicht, solltest du überprüfen, ob es sich um den korrekten
                    Stream für deine Veranstaltung handelt.
                    <button
                        class="btn btn-warning"
                        @click="$emit('wrong')"
                    >
                        Ist das vielleicht der falsche Stream?
                    </button>
                </template>
            </CheckedProcessItem>
        </div>
        <hr />
        <div>
            Status:
            <span
                class="badge"
                :class="'badge-' + statusBadgeClass()"
                >{{ status.lifeCycleStatus }}</span
            >
            <div style="font-size: 0.8em">
                {{ statusHelp() }}
            </div>
        </div>
        <div
            v-if="statusNeedsResolving()"
            class="alert"
            :class="'alert-' + statusBadgeClass()"
        >
            <div v-if="service">
                Um dieses Problem zu lösen, kannst du versuchen, den Stream erneut zu aktivieren.
                <button
                    class="btn btn-secondary"
                    @click="reactivate"
                >
                    Erneut aktivieren
                </button>
                <hr />
                Wenn das das Problem nicht löst, kannst du den Stream auch komplett zurücksetzen.
                Dabei wird der dem Gottesdienst zugeordnete Stream auf Youtube komplett gelöscht und
                ein neuer Stream angelegt.<br />
                <b>Achtung!</b> Durch diese Aktion ändern sich auch alle Links zum Youtube-Video.
                Alle bisherigen Links führen dann zu einer Fehlermeldung. Diesen Lösungsversuch
                solltest du nur anwenden, wenn alles andere nicht geholfen hat.
                <button
                    class="btn btn-danger"
                    @click="reset"
                >
                    Komplett zurücksetzen
                </button>
                <br />
            </div>
            <div v-else>
                Probleme mit einem direkt auf YouTube (nicht über den Pfarrplaner) angelegten Stream
                kannst du nur direkt im
                <a
                    title="Zum Live"
                    target="_blank"
                    :href="'https://studio.youtube.com/video/' + broadcastId + '/livestreaming'"
                >
                    Live Control Room</a
                >
                lösen (vorausgesetzt, du hast Zugang dazu).
            </div>
        </div>
        <hr />
        <a
            class="btn btn-secondary"
            title="Zum Youtube-Video"
            target="_blank"
            :href="'https://youtu.be/' + broadcastId"
        >
            <span class="mdi mdi-youtube" /> YouTube
        </a>
        <a
            class="btn btn-secondary"
            title="Zum Live Control Room (Zugangsdaten benötigt!)"
            target="_blank"
            :href="'https://studio.youtube.com/video/' + broadcastId + '/livestreaming'"
        >
            <span class="mdi mdi-video" /> Live Control Room
        </a>
        <div style="font-size: 0.8em">
            Der Zugang zum Live Control Room ist nur mit entsprechenden Zugangsdaten (Benutzername,
            Passwort) möglich.
        </div>
        <hr />
        <h3>Allgemeine Problemlösung</h3>
        <div
            v-if="service"
            class="alert alert-light"
        >
            Um bisher nicht genannte Probleme zu lösen, kannst du versuchen, den Stream erneut zu
            aktivieren.
            <button
                class="btn btn-secondary"
                @click="reactivate"
            >
                Erneut aktivieren
            </button>
            <hr />
            Wenn das das Problem nicht löst, kannst du den Stream auch komplett zurücksetzen. Dabei
            wird der dem Gottesdienst zugeordnete Stream auf Youtube komplett gelöscht und ein neuer
            Stream angelegt.<br />
            <b>Achtung!</b> Durch diese Aktion ändern sich auch alle Links zum Youtube-Video. Alle
            bisherigen Links führen dann zu einer Fehlermeldung. Diesen Lösungsversuch solltest du
            nur anwenden, wenn alles andere nicht geholfen hat.
            <button
                class="btn btn-danger"
                @click="reset"
            >
                Komplett zurücksetzen
            </button>
            <br />
        </div>
        <div v-else>
            Probleme mit einem direkt auf YouTube (nicht über den Pfarrplaner) angelegten Stream
            kannst du nur direkt im
            <a
                title="Zum Live"
                target="_blank"
                :href="'https://studio.youtube.com/video/' + broadcastId + '/livestreaming'"
            >
                Live Control Room</a
            >
            lösen (vorausgesetzt, du hast Zugang dazu).
        </div>
    </div>
</template>

<script>
import CheckedProcessItem from '../../Ui/elements/CheckedProcessItem.vue'

/**
 * Gottesdienst, dem der betrachtete Stream zugeordnet ist.
 *
 * @typedef {{
 *   id: number | string,
 *   titleText: string,
 *   date: string,
 *   timeText: string,
 *   locationText: string,
 *   city: { youtube_auto_startstop: boolean },
 * }} BroadcastService
 */

/**
 * Von YouTube gelieferte Angaben zum Stream.
 *
 * @typedef {{ title: string, scheduledStartTime: string }} BroadcastSnippet
 */

/**
 * Einstellungen für den automatischen Start und Stopp des Streams.
 *
 * @typedef {{ enableAutoStart: boolean, enableAutoStop: boolean }} BroadcastContentDetails
 */

/**
 * Lebenszyklusstatus des Streams.
 *
 * @typedef {{ lifeCycleStatus: string }} BroadcastStatus
 */

export default {
    name: 'ActiveBroadcast',
    components: { CheckedProcessItem },
    props: {
        broadcast: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        actionUrls: {
            /** @type { import('vue').PropType<Record<string, Record<string, string>>> } */
            type: Object,
            /** Liefert leere URL-Karten als Standardwert. */
            default: () => ({ activateService: {}, resetService: {}, activateBroadcast: {} }),
        },
    },
    emits: ['wrong'],
    computed: {
        /**
         * Gibt den zugeordneten Gottesdienst in seiner konkreten Struktur zurück.
         *
         * @returns {BroadcastService | null} Gottesdienst oder null ohne Zuordnung.
         */
        service() {
            return /** @type {BroadcastService | null} */ (this.broadcast['service'])
        },
        /**
         * Gibt die YouTube-Angaben zum Stream zurück.
         *
         * @returns {BroadcastSnippet} Titel und geplante Startzeit des Streams.
         */
        snippet() {
            return /** @type {BroadcastSnippet} */ (this.broadcast['snippet'])
        },
        /**
         * Gibt die Auto-Start/Stop-Einstellungen des Streams zurück.
         *
         * @returns {BroadcastContentDetails} Auto-Start und Auto-Stop.
         */
        contentDetails() {
            return /** @type {BroadcastContentDetails} */ (this.broadcast['contentDetails'])
        },
        /**
         * Gibt den Lebenszyklusstatus des Streams zurück.
         *
         * @returns {BroadcastStatus} Status des Streams.
         */
        status() {
            return /** @type {BroadcastStatus} */ (this.broadcast['status'])
        },
        /**
         * Gibt die YouTube-Kennung des Streams für Verlinkungen zurück.
         *
         * @returns {string | number} Kennung des Streams.
         */
        broadcastId() {
            return /** @type {string | number} */ (this.broadcast['id'])
        },
    },
    methods: {
        reactivate() {
            if (this.service) this.reactivateService()
        },
        reactivateService() {
            const serviceId = /** @type {BroadcastService} */ (this.service).id
            const urls = /** @type {Record<string, string>} */ (
                this.actionUrls['activateService'] ?? {}
            )
            const url = urls[String(serviceId)]
            if (!url) return
            this.$inertia.post(url, { preserveState: false })
        },
        reactivateBroadcast() {
            const urls = /** @type {Record<string, string>} */ (
                this.actionUrls['activateBroadcast'] ?? {}
            )
            const url = urls[String(this.broadcastId)]
            if (!url) return
            this.$inertia.post(url, { preserveState: false })
        },
        reset() {
            const serviceId = /** @type {BroadcastService} */ (this.service).id
            const urls = /** @type {Record<string, string>} */ (
                this.actionUrls['resetService'] ?? {}
            )
            const url = urls[String(serviceId)]
            if (!url) return
            this.$inertia.post(url, { preserveState: false })
        },
        /**
         * Erzeugt einen Link zum YouTube-Live-Studio.
         *
         * @param {string} title Anzeigetext des Links.
         * @returns {string} HTML des Links.
         */
        ccLink(title) {
            return (
                '<a target="blank" href="https://studio.youtube.com/video/' +
                this.broadcastId +
                '/livestreaming">' +
                title +
                '</a>'
            )
        },
        statusNeedsResolving() {
            switch (this.status.lifeCycleStatus) {
                case 'complete':
                case 'created':
                case 'revoked':
                case 'testStarting':
                case 'testing':
                    return true
                case 'livestarting':
                case 'ready':
                case 'live':
                    return false
            }
            return true
        },
        statusHelp() {
            switch (this.status.lifeCycleStatus) {
                case 'complete':
                    return 'Der Stream ist bereits beendet. Wenn das nicht so sein sollte, kannst du hier versuchen, das Problem zu lösen:'
                case 'created':
                    return (
                        'Der Stream ist angelegt, hat aber unvollständige Einstellungen und ist nicht bereit, live zu gehen. Klicke auf "Problem lösen" oder überprüfe die Einstellungen direkt im ' +
                        this.ccLink('Live Control Room') +
                        '.'
                    )
                case 'live':
                    return 'Der Stream ist auf Sendung.'
                case 'livestarting':
                    return 'Der Stream geht gerade auf Sendung.'
                case 'ready': {
                    let text = 'Der Stream ist bereit, auf Sendung zu gehen. '
                    if (this.contentDetails.enableAutoStart) {
                        text += 'Sende deine Daten, um automatisch live zu gehen.'
                    } else {
                        text +=
                            'Stelle sicher, dass du Daten sendest und schalte den Stream anschließend im ' +
                            this.ccLink('Live Control Room') +
                            ' auf live.'
                    }
                    return text
                }
                case 'revoked':
                    return 'Der Stream ist wurde durch einen Admin entfernt. Da gibt es vermutlich nichts, was du jetzt selbst machen kannst, um das Problem zu lösen.'
                case 'testStarting':
                    return 'Der Stream wechselt gerade in den Teststatus.'
                case 'testing':
                    return 'Der Stream ist im Testmodus und nur für den Kanalinhaber sichtbar.'
            }
            return 'Unbekannter Status'
        },
        statusBadgeClass() {
            switch (this.status.lifeCycleStatus) {
                case 'complete':
                    return 'danger'
                case 'created':
                    return 'warning'
                case 'live':
                    return 'success'
                case 'livestarting':
                    return 'info'
                case 'ready':
                    return 'info'
                case 'revoked':
                    return 'danger'
                case 'testStarting':
                    return 'warning'
                case 'testing':
                    return 'warning'
            }
            return 'warning'
        },
    },
}
</script>

<style scoped>
.alert a.btn {
    text-decoration: none;
}

.video-container {
    position: relative;
    padding-bottom: 56.25%;
    padding-top: 0;
    height: 0;
    overflow: hidden;
}

.video-container iframe,
.video-container object,
.video-container embed {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
}
</style>
