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
    <admin-layout :title="getTitle()">
        <template #navbar-left>
            <SaveButton @click="saveCity" />
            <NavButton
                v-if="googleAuthAvailable"
                class="ms-1"
                icon="mdi mdi-google"
                :title="googleAuthTitle"
                @click="authenticateGoogle"
            >
                {{ googleAuthLabel }}
            </NavButton>
            <NavButton
                v-if="canDelete"
                class="ms-1"
                type="danger"
                icon="mdi mdi-delete"
                @click="deleteCity"
            >
                Löschen
            </NavButton>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    title="Allgemeines"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="offerings"
                    title="Opfer"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="parishes"
                    title="Pfarrämter"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="streaming"
                    title="Streaming"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="locations"
                    title="Veranstaltungsorte"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="integrations"
                    title="Weitere Integrationen"
                    :active-tab="activeTab"
                />
                <TabHeader
                    v-if="!myCity.is_org"
                    id="ads"
                    title="Werbung"
                    :active-tab="activeTab"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <FormInput
                    :model-value="myCity.name ?? null"
                    name="name"
                    label="Name der Kirchengemeinde"
                    autofocus
                    @update:model-value="myCity.name = $event"
                />
                <FormInput
                    :model-value="myCity.official_name ?? null"
                    name="offical_name"
                    label="Offizielle Bezeichnung"
                    @update:model-value="myCity.official_name = $event"
                />
                <FormCheck
                    v-model="myCity.is_org"
                    class="mt-2"
                    name="is_org"
                    label="Diese Kirchengemeinde ist eine Sammelgemeinde für mehrere Einzelgemeinden"
                />
                <FormSelectize
                    v-if="myCity.is_org"
                    v-model="myCity.childIds"
                    name="childIds[]"
                    label="Zugehörige Einzelgemeinden"
                    :options="Object.values(possibleChildren)"
                    multiple
                />

                <FormInput
                    :model-value="myCity.homepage ?? null"
                    class="mt-2"
                    name="homepage"
                    label="Homepage der Kirchengemeinde"
                    @update:model-value="myCity.homepage = $event"
                />
                <FormImageAttacher
                    v-if="city['id']"
                    :model-value="myCity.logo ?? null"
                    label="Logo der Kirchengemeinde"
                    :attach-route="route('city.attach', { city: myCity.id, field: 'logo' })"
                    :detach-route="route('city.detach', { city: myCity.id, field: 'logo' })"
                    @update:model-value="myCity.logo = $event"
                />
                <div
                    v-else
                    class="form-group"
                >
                    <label>Logo der Kirchengemeinde</label>
                    Die Kirchengemeinde muss erst gespeichert werden, bevor ein Logo hochgeladen
                    werden kann.
                </div>
                <FormSelectize
                    v-if="ministriesLoaded"
                    v-model="myCity.default_ministries"
                    multiple
                    name="default_ministries"
                    label="Diese Dienste immer mit anzeigen"
                    :options="myMinistries"
                />
                <div v-else>
                    <span class="mdi mdi-spin mdi-loading" /> Diensteliste wird geladen...
                </div>
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="offerings"
                :active-tab="activeTab"
            >
                <FormInput
                    :model-value="myCity.default_offering_goal ?? null"
                    name="default_offering_goal"
                    label="Opferzweck, wenn nicht angegeben"
                    @update:model-value="myCity.default_offering_goal = $event"
                />
                <FormInput
                    :model-value="myCity.default_offering_description ?? null"
                    name="default_offering_description"
                    label="Opferbeschreibung bei leerem Opferzweck"
                    @update:model-value="myCity.default_offering_description = $event"
                />
                <FormInput
                    :model-value="myCity.default_funeral_offering_goal ?? null"
                    name="default_funeral_offering_goal"
                    label="Opferzweck für Beerdigungen"
                    @update:model-value="myCity.default_funeral_offering_goal = $event"
                />
                <FormInput
                    :model-value="myCity.default_funeral_offering_description ?? null"
                    name="default_funeral_offering_description"
                    label="Opferbeschreibung bei Beerdigungen"
                    @update:model-value="myCity.default_funeral_offering_description = $event"
                />
                <FormInput
                    :model-value="myCity.default_wedding_offering_goal ?? null"
                    name="default_wedding_offering_goal"
                    label="Opferzweck für Trauungen"
                    @update:model-value="myCity.default_wedding_offering_goal = $event"
                />
                <FormInput
                    :model-value="myCity.default_wedding_offering_description ?? null"
                    name="default_wedding_offering_description"
                    label="Opferbeschreibung bei Trauungen"
                    @update:model-value="myCity.default_wedding_offering_description = $event"
                />
                <FormInput
                    :model-value="myCity.default_offering_url ?? null"
                    name="default_offering_url"
                    label="Allgemeine Spendenseite"
                    @update:model-value="myCity.default_offering_url = $event"
                />
                <FormInput
                    :model-value="myCity.offering_certificate_email ?? null"
                    name="offering_certificate_email"
                    type="email"
                    label="Opferurkunde automatisch versenden an:"
                    @update:model-value="myCity.offering_certificate_email = $event"
                />
                <FormCheck
                    v-model="myCity.electronic_offering_signatures"
                    name="electronic_offering_signatures"
                    label="Elektronische Unterschriften bei der öffentlichen Opfererfassung verlangen"
                />
                <div
                    v-if="city['id']"
                    class="mt-3 rounded border p-3"
                >
                    <div class="fw-bold mb-2">Öffentliche Opfererfassung</div>
                    <div class="input-group mb-3">
                        <input
                            class="form-control"
                            readonly
                            :value="offeringsUrl"
                            aria-label="Signierter Link zur Opfererfassung"
                        />
                        <a
                            class="btn btn-outline-secondary"
                            :href="offeringsUrl ?? undefined"
                            target="_blank"
                            rel="noopener"
                            >Öffnen</a
                        >
                    </div>
                    <img
                        :src="offeringsQrUrl ?? undefined"
                        alt="QR-Code für die öffentliche Opfererfassung"
                        class="offering-qr"
                    />
                </div>
                <FormInput
                    :model-value="myCity.iban ?? null"
                    name="iban"
                    label="Bankkonto (IBAN)"
                    @update:model-value="myCity.iban = $event"
                />
                <FormInput
                    :model-value="myCity.bic ?? null"
                    name="bic"
                    label="Bankkonto (BIC)"
                    @update:model-value="myCity.bic = $event"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="streaming"
                :active-tab="activeTab"
            >
                <div
                    class="alert"
                    :class="'alert-' + googleConnectionHint.type"
                >
                    {{ googleConnectionHint.text }}
                </div>
                <FormInput
                    :model-value="myCity.youtube_channel_url ?? null"
                    name="youtube_channel_url"
                    label="URL für den YouTube-Kanal"
                    @update:model-value="myCity.youtube_channel_url = $event"
                />
                <FormSelectize
                    v-model="myCity.youtube_active_stream_id"
                    name="youtube_active_stream_id"
                    label="Streamschlüssel für die aktive Sendung"
                    :options="streamOptions"
                />
                <FormSelectize
                    v-model="myCity.youtube_passive_stream_id"
                    name="youtube_passive_stream_id"
                    label="Streamschlüssel für inaktive Sendungen"
                    :options="streamOptions"
                />
                <FormCheck
                    v-model="myCity.youtube_auto_startstop"
                    name="youtube_auto_startstop"
                    label="Sendungen automatisch starten und stoppen "
                />
                <FormCheck
                    v-model="myCity.youtube_self_declared_for_children"
                    name="youtube_self_declared_for_children"
                    label="Sendungen als Kindersendungen markieren"
                />
                <FormInput
                    :model-value="myCity.youtube_cutoff_days ?? null"
                    type="number"
                    name="youtube_cutoff_days"
                    label="Aufzeichnungen auf Youtube nach __ Tagen automatisch auf privat schalten"
                    @update:model-value="myCity.youtube_cutoff_days = $event"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="locations"
                :active-tab="activeTab"
            >
                <ModelIndexList
                    :records="cityLocations"
                    :can-create="true"
                    title="Veranstaltungsorte"
                    label-by="name"
                    create-label="Neuer Veranstaltungsort"
                    :create-route="route('admin.locations.create', { city: city['id'] })"
                    delete-route-name="admin.location.destroy"
                    edit-route-name="admin.location.edit"
                    model-label="Veranstaltungsort"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="parishes"
                :active-tab="activeTab"
            >
                <ModelIndexList
                    :records="cityParishes"
                    :can-create="true"
                    title="Pfarrämter"
                    label-by="name"
                    create-label="Neues Pfarramt"
                    :create-route="route('admin.parishes.create', { city: city['id'] })"
                    delete-route-name="admin.parish.destroy"
                    edit-route-name="admin.parish.edit"
                    model-label="Pfarramt"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="integrations"
                :active-tab="activeTab"
            >
                <Accordion id="integrationsAccordion2">
                    <AccordionElement
                        title="KonfiApp"
                        image="/img/external/konfiapp.png"
                    >
                        <p>
                            Die
                            <a
                                href="https://konfiapp.de"
                                target="_blank"
                                >KonfiApp</a
                            >
                            von Philipp Dormann bietet viele Möglichkeiten, mit Konfis in Kontakt zu
                            bleiben.
                        </p>
                        <h5>Der Pfarrplaner bietet aktuell folgende Integrationsmöglichkeiten:</h5>
                        <ul>
                            <li>
                                Im Pfarrplaner angelegte Gottesdienste können einem
                                Veranstaltungstyp in der KonfiApp zugewiesen werden. Beim Speichern
                                wird dann automatisch ein passender QR-Code in der KonfiApp
                                angelegt.
                            </li>
                        </ul>
                        <p>
                            Für die Integration der KonfiApp ist ein API-Schlüssel erforderlich.
                            Dieser kann im Verwaltungsbereich der KonfiApp über folgenden Link
                            angelegt werden:
                            <a
                                href="https://verwaltung.konfiapp.de/administration/api-tokens/"
                                target="_blank"
                                >https://verwaltung.konfiapp.de/administration/api-tokens/</a
                            >. Der dort erstellte Schlüssel muss in das untenstehende Eingabefeld
                            kopiert werden. In der anschließenden Übersicht in der KonfiApp können
                            für den Schlüssel sogenannte "Scopes" aktiviert werden. Folgende Scopes
                            sind für das Funktionieren der Integration erforderlich:
                        </p>
                        <p>
                            <span class="badge bg-secondary">veranstaltungen.read</span>
                            <span class="badge bg-secondary">veranstaltungen.qr.read</span>
                            <span class="badge bg-secondary">veranstaltungen.qr.create</span>
                            <span class="badge bg-secondary">veranstaltungen.qr.delete</span>
                        </p>
                        <FormInput
                            :model-value="konfiAppKey"
                            name="konfiapp_apikey"
                            label="API-Schlüssel für die KonfiApp"
                            :help="
                                myCity.hasKonfiAppKey
                                    ? 'Es ist bereits ein API-Schlüssel hinterlegt. Leer lassen, um ihn zu behalten.'
                                    : ''
                            "
                            @update:model-value="konfiAppKey = $event"
                        />
                        <KonfiAppEventTypeSelect
                            v-if="myCity.hasKonfiAppKey || konfiAppKey"
                            :model-value="myCity.konfiapp_default_type ?? null"
                            name="konfiapp_event_type"
                            label="Veranstaltungsart in der KonfiApp"
                            :city="myCity"
                            @update:model-value="myCity.konfiapp_default_type = $event"
                        />
                    </AccordionElement>
                    <AccordionElement
                        title="CommuniApp"
                        image="/img/external/communiapp.png"
                    >
                        <p>
                            Die
                            <a
                                href="https://www.communiapp.de"
                                target="_blank"
                                >CommuniApp</a
                            >
                            bietet viele Möglichkeiten, als Gemeinde in Kontakt zu bleiben.
                        </p>
                        <h5>Der Pfarrplaner bietet aktuell folgende Integrationsmöglichkeiten:</h5>
                        <ul>
                            <li>
                                Im Pfarrplaner angelegte Gottesdienste können automatisch in der
                                CommuniApp angelegt werden. Bei dieser Integration können auch
                                weitere Termine aus Outlook bzw. aus dem OnlinePlaner verwendet
                                werden.
                            </li>
                        </ul>
                        <p>
                            Für die Integration der CommuniApp ist ein API-Schlüssel erforderlich.
                            Dieser kann im Verwaltungsbereich der CommuniApp unter Admin >
                            Integrationen > Rest-Api angelegt werden. Der dort erstellte Schlüssel
                            muss in das untenstehende Eingabefeld kopiert werden.
                        </p>
                        <FormTextarea
                            :model-value="communiAppToken"
                            name="communiapp_token"
                            label="Zugangstoken für die CommuniApp"
                            :help="
                                myCity.hasCommuniAppToken
                                    ? 'Es ist bereits ein Zugangstoken hinterlegt. Leer lassen, um es zu behalten.'
                                    : ''
                            "
                            @update:model-value="communiAppToken = $event"
                        />
                        <FormInput
                            :model-value="myCity.communiapp_default_group_id ?? null"
                            name="communiapp_default_group_id"
                            label="Gruppen-ID der Hauptgruppe"
                            @update:model-value="myCity.communiapp_default_group_id = $event"
                        />
                        <FormInput
                            :model-value="myCity.communiapp_url ?? null"
                            name="communiapp_url"
                            label="URL der App"
                            @update:model-value="myCity.communiapp_url = $event"
                        />
                    </AccordionElement>
                </Accordion>
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="ads"
                :active-tab="activeTab"
            >
                <ModelIndexList
                    :records="cityAdChannels"
                    :can-create="true"
                    title="Werbekanäle"
                    create-label="Neuer Werbekanal"
                    :create-route="route('admin.adchannels.create', { city: city['id'] })"
                    delete-route-name="admin.adchannel.destroy"
                    edit-route-name="admin.adchannel.edit"
                    model-label="Werbekanal"
                />
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import { typedApi } from '../../../components/LiturgyEditor/Types/ApiClient.js'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import FormImageAttacher from '../../../components/Ui/forms/FormImageAttacher.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import KonfiAppEventTypeSelect from '../../../components/Ui/elements/KonfiAppEventTypeSelect.vue'
import Accordion from '../../../components/Ui/accordion/Accordion.vue'
import AccordionElement from '../../../components/Ui/accordion/AccordionElement.vue'
import ModelIndexList from '../../../components/Admin/ModelIndexList.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'

/**
 * Felder mit Integration secrets, die nur serverseitig verwaltet werden.
 *
 * @type {string[]}
 */
const SECRET_FIELDS = [
    'google_auth_code',
    'google_access_token',
    'google_refresh_token',
    'konfiapp_apikey',
    'communiapp_token',
    'op_customer_key',
    'op_customer_token',
]

/**
 * Kopiert die Gemeinde aus den Inertia-Props ohne Geheimniswerte.
 *
 * @param {Record<string, unknown>} city Gemeinde aus den Props.
 * @returns {Record<string, unknown>} Kopie ohne tokens und API-Schlüssel.
 */
const cityWithoutSecrets = (city) => {
    const copy = { ...city }
    SECRET_FIELDS.forEach((field) => delete copy[field])
    return copy
}

/**
 * Liefert ein leeres Array als Standardwert für Options-Properties.
 *
 * @returns {Array<unknown>} Ein neues, leeres Array.
 */
const emptyArrayDefault = () => []

/**
 * Liefert ein leeres Objekt als Standardwert für Options-Properties.
 *
 * @returns {Object} Ein neues, leeres Objekt.
 */
const emptyObjectDefault = () => ({})

/**
 * Bearbeitbare Kirchengemeinde mit allen im Formular verwendeten Feldern.
 *
 * @typedef {Object} EditableCity
 * @property {number|string} [id] Datenbankkennung der Gemeinde.
 * @property {string} [name] Name der Kirchengemeinde.
 * @property {string} [official_name] Offizielle Bezeichnung.
 * @property {boolean} is_org Kennzeichen einer Sammelgemeinde.
 * @property {{id: number|string}[]} children Zugehörige Einzelgemeinden.
 * @property {(number|string)[]} childIds Ausgewählte Einzelgemeinden.
 * @property {string} [homepage] Webseite der Gemeinde.
 * @property {string} [logo] Logo der Gemeinde.
 * @property {(number|string)[]} [default_ministries] Immer anzuzeigende Dienste.
 * @property {string} [default_offering_goal] Standard-Opferzweck.
 * @property {string} [default_offering_description] Standard-Opferbeschreibung.
 * @property {string} [default_funeral_offering_goal] Opferzweck für Beerdigungen.
 * @property {string} [default_funeral_offering_description] Opferbeschreibung für Beerdigungen.
 * @property {string} [default_wedding_offering_goal] Opferzweck für Trauungen.
 * @property {string} [default_wedding_offering_description] Opferbeschreibung für Trauungen.
 * @property {string} [default_offering_url] Allgemeine Spendenseite.
 * @property {string} [offering_certificate_email] Empfänger der Opferurkunde.
 * @property {boolean} [electronic_offering_signatures] Elektronische Unterschriften erforderlich.
 * @property {string} [iban] IBAN des Gemeindekontos.
 * @property {string} [bic] BIC des Gemeindekontos.
 * @property {string} [youtube_channel_url] URL des YouTube-Kanals.
 * @property {string} [youtube_active_stream_id] Streamschlüssel der aktiven Sendung.
 * @property {string} [youtube_passive_stream_id] Streamschlüssel inaktiver Sendungen.
 * @property {boolean} [youtube_auto_startstop] Sendungen automatisch schalten.
 * @property {boolean} [youtube_self_declared_for_children] Sendungen als Kindersendungen markieren.
 * @property {number|string} [youtube_cutoff_days] Tage bis zur Privatschaltung.
 * @property {boolean} [hasGoogleToken] Ob ein Google-Zugriffstoken hinterlegt ist.
 * @property {boolean} [hasKonfiAppKey] Ob ein KonfiApp-API-Schlüssel hinterlegt ist.
 * @property {string} [konfiapp_default_type] Standard-Veranstaltungsart in der KonfiApp.
 * @property {boolean} [hasCommuniAppToken] Ob ein CommuniApp-Zugangstoken hinterlegt ist.
 * @property {string} [communiapp_default_group_id] Standardgruppe der CommuniApp.
 * @property {string} [communiapp_url] URL der CommuniApp.
 */

export default {
    name: 'Editor',
    components: {
        SaveButton,
        NavButton,
        ModelIndexList,
        AccordionElement,
        Accordion,
        KonfiAppEventTypeSelect,
        FormTextarea,
        FormImageAttacher,
        FormCheck,
        FormSelectize,
        FormInput,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
    },
    props: {
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        streams: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        ministries: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        tab: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        canDelete: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        googleConfigured: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        youtubeStreamsError: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        possibleChildren: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        offeringsUrl: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        offeringsQrUrl: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
    },
    data() {
        /** @type {{ id: string, name: string }[]} */
        const myMinistries = []
        const streamOptions = []
        for (const streamKey in this.streams) {
            streamOptions.push({ id: streamKey, name: this.streams[streamKey] })
        }

        /** @type {Array<{ id: number | string }>} */
        const children = /** @type {Array<{ id: number | string }>} */ (
            /** @type {unknown} */ (this.city['children'] || [])
        )
        const myCity = /** @type {EditableCity} */ (
            /** @type {unknown} */ ({
                is_org: false,
                children,
                ...cityWithoutSecrets(this.city),
            })
        )
        /** @type {Array<number | string>} */
        const childIds = []
        children.forEach((child) => childIds.push(child.id))
        myCity.childIds = childIds

        const currentUser = /** @type {{ data: { api_token: string } }} */ (
            /** @type {unknown} */ (this.$page.props.currentUser)
        )
        return {
            apiToken: currentUser.data.api_token,
            myMinistries,
            ministriesLoaded: false,
            myCity,
            konfiAppKey: '',
            communiAppToken: '',
            activeTab: this.tab || 'home',
            streamOptions: streamOptions,
        }
    },
    computed: {
        /**
         * Liste der Veranstaltungsorte der Gemeinde.
         *
         * @returns {unknown[]} Veranstaltungsorte.
         */
        cityLocations() {
            return /** @type {unknown[]} */ (/** @type {unknown} */ (this.city['locations'] || []))
        },
        /**
         * Liste der Pfarrämter der Gemeinde.
         *
         * @returns {unknown[]} Pfarrämter.
         */
        cityParishes() {
            return /** @type {unknown[]} */ (/** @type {unknown} */ (this.city['parishes'] || []))
        },
        /**
         * Liste der Werbekanäle der Gemeinde.
         *
         * @returns {unknown[]} Werbekanäle.
         */
        cityAdChannels() {
            return /** @type {unknown[]} */ (
                /** @type {unknown} */ (this.city['ad_channels'] || [])
            )
        },
        /**
         * Ob die Google-OAuth-Schaltfläche für diese Gemeinde angeboten wird.
         *
         * @returns {boolean} Wahr für gespeicherte Einzelgemeinden bei konfigurierter Google-Integration.
         */
        googleAuthAvailable() {
            return Boolean(this.city['id']) && !this.myCity.is_org && this.googleConfigured
        },
        /**
         * Liefert die Beschriftung der Google-OAuth-Schaltfläche.
         *
         * @returns {string} Beschriftung abhängig vom gespeicherten Zugriffstoken.
         */
        googleAuthLabel() {
            return this.city['hasGoogleToken'] ? 'Google neu verbinden' : 'Mit Google verbinden'
        },
        /**
         * Liefert den Tooltip der Google-OAuth-Schaltfläche.
         *
         * @returns {string} Erklärung der Aktion.
         */
        googleAuthTitle() {
            return this.city['hasGoogleToken']
                ? 'Google-Zugriff für YouTube erneuern'
                : 'Google-Zugriff für YouTube verbinden'
        },
        /**
         * Liefert den Status-Hinweis zur Google-Verbindung im Streaming-Reiter.
         *
         * @returns {{ type: string, text: string }} Hinweisart und Meldung.
         */
        googleConnectionHint() {
            if (!this.googleConfigured) {
                return {
                    type: 'secondary',
                    text: 'Die Google-YouTube-Integration ist auf dieser Installation nicht konfiguriert.',
                }
            }
            if (!this.myCity.hasGoogleToken) {
                return {
                    type: 'info',
                    text: 'Google ist für diese Gemeinde noch nicht verbunden. Nutze „Mit Google verbinden“ in der oberen Leiste.',
                }
            }
            if (this.youtubeStreamsError) {
                return {
                    type: 'warning',
                    text: 'Die YouTube-Streamschlüssel konnten nicht geladen werden. Möglicherweise ist die Google-Verbindung abgelaufen. Nutze „Google neu verbinden“ in der oberen Leiste.',
                }
            }

            return {
                type: 'success',
                text: 'Google ist für YouTube verbunden.',
            }
        },
    },
    created() {
        typedApi(this.$api)()
            .get(route('api.ministries.list'))
            .then((response) => {
                /** @type {Record<string, { category: string }>} */
                const ministries = response.data
                for (const ministryKey in ministries) {
                    const ministry = ministries[ministryKey]
                    if (!ministry) continue
                    this.myMinistries.push({
                        id: ministry.category,
                        name: ministry.category,
                    })
                }
                this.ministriesLoaded = true
            })
    },
    methods: {
        getTitle() {
            return this.city['id']
                ? 'Kirchengemeinde "' + String(this.city['name']) + '" bearbeiten'
                : 'Neue Kirchengemeinde anlegen'
        },
        /**
         * Speichert die Gemeinde und überträgt neu eingegebene Integration secrets.
         *
         * @returns {void}
         */
        saveCity() {
            const values = /** @type {Record<string, unknown>} */ (
                /** @type {unknown} */ ({ ...this.myCity })
            )
            if (this.konfiAppKey) values['konfiapp_apikey'] = this.konfiAppKey
            if (this.communiAppToken) values['communiapp_token'] = this.communiAppToken
            const payload = /** @type {import('@inertiajs/core').RequestPayload} */ (
                /** @type {unknown} */ (values)
            )
            // new admin route
            if (this.city['id']) {
                this.$inertia.patch(
                    route('admin.city.update', { modelId: this.city['id'] }),
                    payload,
                )
            } else {
                this.$inertia.post(route('admin.cities.store'), payload)
            }
        },
        /**
         * Startet den Google-OAuth-Vorgang für die aktuelle Gemeinde.
         *
         * Die Navigation erfolgt bewusst über `window.location`, weil die
         * OAuth-Route zu Google weiterleitet und nicht als Inertia-Antwort
         * geladen werden kann.
         *
         * @returns {void}
         */
        authenticateGoogle() {
            const cityId = this.city['id']
            if (!cityId || !this.googleConfigured) return
            const nextStep = route('admin.city.edit', { modelId: cityId }, false)
            window.location.href = route('google-auth', {
                city: cityId,
                nextStep,
            })
        },
        deleteCity() {
            if (!this.canDelete) return
            if (confirm('Willst du diese Kirchengemeinde wirklich unwiderruflich löschen?')) {
                this.$inertia.delete(
                    route(
                        'admin.city.destroy',
                        /** @type {Record<string, unknown>} */ (
                            /** @type {unknown} */ (this.city['id'])
                        ),
                    ),
                )
            }
        },
    },
}
</script>

<style scoped>
.offering-qr {
    display: block;
    width: 180px;
    max-width: 100%;
    image-rendering: pixelated;
}
</style>
