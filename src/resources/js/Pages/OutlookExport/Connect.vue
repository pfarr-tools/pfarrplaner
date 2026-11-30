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
    <admin-layout title="Mit Outlook verbinden">
        <FormSelectize
            v-model="myType"
            label="Welche Art von Kalender möchtest du mit Outlook verbinden?"
            :options="calendarLinks"
        />
        <div
            v-if="link && link.needs.includes('cities')"
            :key="link.id"
        >
            <FormSelectize
                v-model="myForm.cities"
                label="Daten für folgende Kirchengemeinden mit einschließen"
                :options="cities"
                multiple
            />
        </div>
        <div
            v-if="link && link.needs.includes('includeHidden')"
            :key="link.id"
        >
            <FormCheck
                v-model="myForm.includeHidden"
                label="Versteckte Gottesdienste mit einbeziehen"
            />
        </div>
        <hr />
        <ol class="steps">
            <li>Öffne Microsoft Outlook und wechsle zur Kalenderansicht.</li>
            <li>Wähle "Start &gt; Kalender öffnen &gt; Aus dem Internet..."</li>
            <li>
                Gib als Speicherort folgenden Link ein:<br />
                <div class="input-group mb-3">
                    <input
                        id="link"
                        type="text"
                        class="form-control"
                        placeholder="Link zum Kalenderexport"
                        aria-label="Link zum Kalenderexport"
                        :value="url"
                        readonly
                    />
                    <div class="input-group-text p-0">
                        <button
                            class="btn btn-outline-secondary"
                            type="button"
                            :disabled="!url"
                            title="In die Zwischenablage kopieren"
                            @click="copyToClipboard"
                        >
                            <span class="fa fa-clipboard" />
                        </button>
                    </div>
                </div>
                <button
                    v-if="!feedToken"
                    class="btn btn-primary"
                    type="button"
                    :disabled="creatingToken"
                    @click="generateCalendarLink"
                >
                    Kalenderlink erzeugen
                </button>
                <p
                    v-if="feedToken"
                    class="small text-muted"
                >
                    Der Zugangsschlüssel wird nur hier angezeigt. Du kannst ihn unter
                    <a :href="route('tokens.index')">Tokens verwalten</a> widerrufen.
                </p>
            </li>
            <li>Klicke auf "Ok".</li>
        </ol>
        <p>Der Kalender erscheint nun wie gewohnt in der Kalenderansicht.</p>
    </admin-layout>
</template>

<script>
import FormSelectize from '../../components/Ui/forms/FormSelectize.vue'
import FormCheck from '../../components/Ui/forms/FormCheck.vue'

/** @typedef {{ id: string|number, needs: string[] }} CalendarLink */
/** @typedef {{ id: string|number }} CityOption */
/** @typedef {{ cities: Array<string|number>, includeHidden: boolean }} CalendarLinkForm */
/** @typedef {{ data: { id: string|number } }} CurrentUser */

export default {
    name: 'Connect',
    components: { FormCheck, FormSelectize },
    props: {
        calendarLinks: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            required: true,
        },
    },
    data() {
        const calendarLinks = /** @type {CalendarLink[]} */ (this.calendarLinks || [])
        const cities = /** @type {CityOption[]} */ (this.cities || [])
        const firstCalendarLink = calendarLinks[0]
        const firstCity = cities[0]
        return {
            myType: firstCalendarLink ? firstCalendarLink.id : null,
            feedToken: /** @type {string | null} */ (null),
            creatingToken: false,
            myForm: /** @type {CalendarLinkForm} */ ({
                cities: firstCity ? [firstCity.id] : [],
                includeHidden: false,
            }),
        }
    },
    computed: {
        /**
         * Ermittelt den gewählten Kalenderlink anhand seiner Kennung.
         *
         * @returns {CalendarLink | undefined} Gewählter Kalenderlink.
         */
        link() {
            const calendarLinks = /** @type {CalendarLink[]} */ (this.calendarLinks || [])
            return calendarLinks.find((item) => item.id === this.myType)
        },
        /**
         * Baut die abonnierbare Kalender-URL mit allen benötigten Parametern.
         *
         * @returns {string} Kalender-URL oder ein leerer String ohne Token.
         */
        url() {
            if (!this.feedToken || !this.link) return ''
            const currentUser = /** @type {CurrentUser} */ (
                /** @type {unknown} */ (this.$page.props.currentUser)
            )
            /** @type {Record<string, string|number>} */
            const data = {
                user: currentUser.data.id,
                token: this.feedToken,
                key: this.link.id,
            }
            if (this.link.needs.includes('cities')) {
                data['cities'] = this.myForm.cities.join(',')
            }
            if (this.link.needs.includes('includeHidden')) {
                data['includeHidden'] = this.myForm.includeHidden ? 1 : 0
            }
            return route('ical.export', data)
        },
    },
    methods: {
        /** Generate a one-time Sanctum token for the selected calendar URL. */
        generateCalendarLink() {
            if (this.creatingToken) return
            this.creatingToken = true
            window.api
                .post(route('ical.token'))
                .then((response) => {
                    this.feedToken = response.data.token
                })
                .catch(() => {
                    window.alert('Der Kalenderlink konnte nicht erzeugt werden.')
                })
                .finally(() => {
                    this.creatingToken = false
                })
        },
        /** Copy the generated subscription URL to the system clipboard. */
        copyToClipboard() {
            window.navigator.clipboard?.writeText(this.url).then(() => {})
        },
    },
}
</script>

<style scoped></style>
