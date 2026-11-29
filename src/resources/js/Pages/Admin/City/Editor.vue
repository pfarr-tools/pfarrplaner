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
                    v-model="myCity.name"
                    name="name"
                    label="Name der Kirchengemeinde"
                    autofocus
                />
                <FormInput
                    v-model="myCity.official_name"
                    name="offical_name"
                    label="Offizielle Bezeichnung"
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
                    v-model="myCity.homepage"
                    class="mt-2"
                    name="homepage"
                    label="Homepage der Kirchengemeinde"
                />
                <FormImageAttacher
                    v-if="city.id"
                    v-model="myCity.logo"
                    label="Logo der Kirchengemeinde"
                    :attach-route="route('city.attach', { city: myCity.id, field: 'logo' })"
                    :detach-route="route('city.detach', { city: myCity.id, field: 'logo' })"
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
                    v-model="myCity.default_offering_goal"
                    name="default_offering_goal"
                    label="Opferzweck, wenn nicht angegeben"
                />
                <FormInput
                    v-model="myCity.default_offering_description"
                    name="default_offering_description"
                    label="Opferbeschreibung bei leerem Opferzweck"
                />
                <FormInput
                    v-model="myCity.default_funeral_offering_goal"
                    name="default_funeral_offering_goal"
                    label="Opferzweck für Beerdigungen"
                />
                <FormInput
                    v-model="myCity.default_funeral_offering_description"
                    name="default_funeral_offering_description"
                    label="Opferbeschreibung bei Beerdigungen"
                />
                <FormInput
                    v-model="myCity.default_wedding_offering_goal"
                    name="default_wedding_offering_goal"
                    label="Opferzweck für Trauungen"
                />
                <FormInput
                    v-model="myCity.default_wedding_offering_description"
                    name="default_wedding_offering_description"
                    label="Opferbeschreibung bei Trauungen"
                />
                <FormInput
                    v-model="myCity.default_offering_url"
                    name="default_offering_url"
                    label="Allgemeine Spendenseite"
                />
                <FormInput
                    v-model="myCity.offering_certificate_email"
                    name="offering_certificate_email"
                    type="email"
                    label="Opferurkunde automatisch versenden an:"
                />
                <FormCheck
                    v-model="myCity.electronic_offering_signatures"
                    name="electronic_offering_signatures"
                    label="Elektronische Unterschriften bei der öffentlichen Opfererfassung verlangen"
                />
                <div
                    v-if="city.id"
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
                            :href="offeringsUrl"
                            target="_blank"
                            rel="noopener"
                            >Öffnen</a
                        >
                    </div>
                    <img
                        :src="offeringsQrUrl"
                        alt="QR-Code für die öffentliche Opfererfassung"
                        class="offering-qr"
                    />
                </div>
                <FormInput
                    v-model="myCity.iban"
                    name="iban"
                    label="Bankkonto (IBAN)"
                />
                <FormInput
                    v-model="myCity.bic"
                    name="bic"
                    label="Bankkonto (BIC)"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="streaming"
                :active-tab="activeTab"
            >
                <FormInput
                    v-model="myCity.youtube_channel_url"
                    name="youtube_channel_url"
                    label="URL für den YouTube-Kanal"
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
                    v-model="myCity.youtube_cutoff_days"
                    type="number"
                    name="youtube_cutoff_days"
                    label="Aufzeichnungen auf Youtube nach __ Tagen automatisch auf privat schalten"
                />
            </Tab>
            <Tab
                v-if="!myCity.is_org"
                id="locations"
                :active-tab="activeTab"
            >
                <ModelIndexList
                    :records="city.locations"
                    :can-create="true"
                    title="Veranstaltungsorte"
                    label-by="name"
                    create-label="Neuer Veranstaltungsort"
                    :create-route="route('admin.locations.create', { city: city.id })"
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
                    :records="city.parishes"
                    :can-create="true"
                    title="Pfarrämter"
                    label-by="name"
                    create-label="Neues Pfarramt"
                    :create-route="route('admin.parishes.create', { city: city.id })"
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
                            v-model="myCity.konfiapp_apikey"
                            name="konfiapp_apikey"
                            label="API-Schlüssel für die KonfiApp"
                        />
                        <KonfiAppEventTypeSelect
                            v-if="myCity.konfiapp_apikey"
                            v-model="myCity.konfiapp_default_type"
                            name="konfiapp_event_type"
                            label="Veranstaltungsart in der KonfiApp"
                            :city="myCity"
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
                            v-model="myCity.communiapp_token"
                            name="communiapp_token"
                            label="Zugangstoken für die CommuniApp"
                        />
                        <FormInput
                            v-model="myCity.communiapp_default_group_id"
                            name="communiapp_default_group_id"
                            label="Gruppen-ID der Hauptgruppe"
                        />
                        <FormInput
                            v-model="myCity.communiapp_url"
                            name="communiapp_url"
                            label="URL der App"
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
                    :records="city.ad_channels"
                    :can-create="true"
                    title="Werbekanäle"
                    create-label="Neuer Werbekanal"
                    :create-route="route('admin.adchannels.create', { city: city.id })"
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
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
        streams: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
        ministries: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: emptyObjectDefault,
        },
        tab: {
            /** @type {import('vue').PropType<any>} */
            type: String,
            default: null,
        },
        canDelete: {
            /** @type {import('vue').PropType<any>} */
            type: Boolean,
            default: false,
        },
        possibleChildren: {
            /** @type { import('vue').PropType<any> } */
            type: Array,
            default: emptyArrayDefault,
        },
        offeringsUrl: {
            /** @type {import('vue').PropType<any>} */
            type: String,
            default: null,
        },
        offeringsQrUrl: {
            /** @type {import('vue').PropType<any>} */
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
        const children = this.city.children || []
        const myCity = {
            is_org: false,
            children,
            ...this.city,
        }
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
            activeTab: this.tab || 'home',
            streamOptions: streamOptions,
        }
    },
    created() {
        typedApi(this.$api)()
            .get(route('api.ministries.list'))
            .then((response) => {
                /** @type {Record<string, { category: string }>} */
                const ministries = response.data
                for (const ministryKey in ministries) {
                    this.myMinistries.push({
                        id: ministries[ministryKey].category,
                        name: ministries[ministryKey].category,
                    })
                }
                this.ministriesLoaded = true
            })
    },
    methods: {
        getTitle() {
            return this.city.id
                ? 'Kirchengemeinde "' + this.city.name + '" bearbeiten'
                : 'Neue Kirchengemeinde anlegen'
        },
        saveCity() {
            // new admin route
            if (this.city.id) {
                this.$inertia.patch(
                    route('admin.city.update', { modelId: this.city.id }),
                    this.myCity,
                )
            } else {
                this.$inertia.post(route('admin.cities.store'), this.myCity)
            }
        },
        deleteCity() {
            if (!this.canDelete) return
            if (confirm('Willst du diese Kirchengemeinde wirklich unwiderruflich löschen?')) {
                this.$inertia.delete(route('admin.city.destroy', this.city.id))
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
