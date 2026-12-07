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
    <admin-layout
        title="Person bearbeiten"
        :flash="$page.props.flash"
    >
        <template #navbar-left>
            <SaveButton @click="saveUser" />
            <NavButton
                type="danger"
                icon="mdi mdi-account-remove"
                title="Benutzer löschen"
                class="ms-1"
                @click="deleteUser"
            >
                Löschen
            </NavButton>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="home"
                    :active-tab="activeTab"
                    title="Person"
                />
                <TabHeader
                    id="account"
                    :active-tab="activeTab"
                    title="Benutzerkonto"
                />
                <TabHeader
                    v-if="myUser.isOfficialUser"
                    id="permissions"
                    :active-tab="activeTab"
                    title="Berechtigungen"
                />
                <TabHeader
                    v-if="myUser.isOfficialUser"
                    id="menu"
                    :active-tab="activeTab"
                    title="Menü"
                />
                <TabHeader
                    v-if="myUser.isOfficialUser"
                    id="homescreen"
                    :active-tab="activeTab"
                    title="Startseite"
                />
                <TabHeader
                    v-if="myUser.isOfficialUser"
                    id="settings"
                    :active-tab="activeTab"
                    title="Alle Einstellungen"
                />
                <TabHeader
                    id="absences"
                    :active-tab="activeTab"
                    title="Urlaub"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="home"
                :active-tab="activeTab"
            >
                <div class="row">
                    <div class="col-md-2">
                        <FormInput
                            :model-value="formTextValue(myUser['title'])"
                            name="title"
                            label="Titel"
                            @update:model-value="myUser['title'] = $event"
                        />
                    </div>
                    <div class="col-md-5">
                        <FormInput
                            :model-value="formTextValue(myUser['first_name'])"
                            name="first_name"
                            label="Vorname"
                            @update:model-value="myUser['first_name'] = $event"
                        />
                    </div>
                    <div class="col-md-5">
                        <FormInput
                            :model-value="formTextValue(myUser['last_name'])"
                            name="last_name"
                            label="Nachname"
                            @update:model-value="myUser['last_name'] = $event"
                        />
                    </div>
                </div>
                <div class="row">
                    <div class="col-md-7">
                        <FormInput
                            :model-value="formTextValue(myUser['office'])"
                            name="office"
                            label="Dienststelle"
                            @update:model-value="myUser['office'] = $event"
                        />
                        <FormTextarea
                            v-model="myUser['address']"
                            name="address"
                            label="Adresse"
                        />
                        <FormInput
                            :model-value="formTextValue(myUser['phone'])"
                            name="phone"
                            label="Telefonnummer"
                            help="Nur Zahlen und Leerzeichen erlaubt"
                            @update:model-value="myUser['phone'] = $event"
                        />
                        <FormInput
                            :model-value="myUser.email ?? null"
                            type="email"
                            name="email"
                            label="E-Mailadresse"
                            :required="Boolean(myUser.isOfficialUser)"
                            @update:model-value="myUser.email = $event"
                        />
                    </div>
                    <div class="col-md-5">
                        <FormImageAttacher
                            v-if="myUser.id"
                            :model-value="
                                typeof myUser['image'] === 'string' ? myUser['image'] : null
                            "
                            name="image"
                            label="Benutzerbild"
                            :attach-route="route('user.attach', { model: myUser.id })"
                            :detach-route="route('user.detach', { model: myUser.id })"
                            @update:model-value="myUser['image'] = $event"
                        />
                        <div v-else>
                            <label>Benutzerbild</label>
                            <div class="alert alert-info">
                                Die Person muss zuerst einmal gespeichert werden, bevor ein Bild
                                angehängt werden kann.
                            </div>
                        </div>
                    </div>
                </div>
            </Tab>
            <Tab
                id="account"
                :active-tab="activeTab"
            >
                <div
                    v-if="!myUser.isOfficialUser"
                    class="alert alert-warning"
                >
                    <span class="text-bold"
                        >Für diese Person wurde bisher noch kein Benutzerkonto angelegt.</span
                    >
                    <FormCheck
                        v-model="myUser.isOfficialUser"
                        label="Benutzerkonto anlegen und Hinweis zur Anmeldung per E-Mail-Link versenden"
                    />
                </div>
                <div v-else>
                    <FormGroup
                        label="E-Mailadresse"
                        help="Die E-Mailadresse ist zugleich auch der Benutzername zur Anmeldung."
                    >
                        <div>
                            <code :key="myUser.email">{{ myUser.email }}</code>
                        </div>
                    </FormGroup>
                    <FormSelectize
                        v-model="myUser.home_cities"
                        name="homeCities[]"
                        multiple
                        label="Diese Person gehört zu folgenden Kirchengemeinden"
                        :options="cities"
                        :settings="{ labelField: 'name', searchFields: ['name'] }"
                    />
                    <FormSelectize
                        v-model="myUser.parishes"
                        name="parishes[]"
                        multiple
                        label="Diese Person hat folgende Pfarrämter inne"
                        :options="parishes"
                        :settings="{ labelField: 'name', searchFields: ['name'] }"
                    />
                </div>
                <TwoFactorRecoveryPanel
                    v-if="
                        twoFactorRecoveryState.canRecover ||
                        twoFactorRecoveryState.history.length ||
                        twoFactorRecoveryState.unavailableReason
                    "
                    :can-recover="twoFactorRecoveryState.canRecover"
                    :history="twoFactorRecoveryState.history"
                    :unavailable-reason="twoFactorRecoveryState.unavailableReason"
                    :recovery-route="route('user.two-factor.recover', [myUser.id])"
                />
                <ManualLoginLinkControl
                    v-if="canManageAccount && myUser.isOfficialUser && !myUser['isLocked']"
                    :user-id="Number(myUser.id)"
                />
                <section
                    v-if="canManageAccount && myUser.isOfficialUser"
                    class="mt-4 border-top pt-3"
                >
                    <h3>Kontosicherheit</h3>
                    <p
                        v-if="myUser['isLocked']"
                        class="alert alert-warning"
                    >
                        Dieses Konto ist gesperrt und kann sich nicht im Web anmelden. DAV-Zugriff
                        bleibt davon unberührt.
                    </p>
                    <div class="d-flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="btn btn-outline-warning"
                            @click="setAccountLock(!myUser['isLocked'])"
                        >
                            {{ myUser['isLocked'] ? 'Konto entsperren' : 'Konto sperren' }}
                        </button>
                        <button
                            type="button"
                            class="btn btn-outline-danger"
                            @click="revokeAllPasskeys"
                        >
                            Alle Passkeys widerrufen
                        </button>
                        <a
                            class="btn btn-outline-secondary"
                            :href="route('admin.user.sessions.index', [myUser.id])"
                            data-testid="manage-user-sessions"
                            >Sitzungen anzeigen</a
                        >
                        <button
                            type="button"
                            class="btn btn-danger"
                            @click="resetAccount"
                        >
                            Konto entfernen
                        </button>
                    </div>
                    <p class="form-text mt-2">
                        Konto entfernen behält die Personendaten, widerruft aber alle
                        Anmeldefaktoren, API-Zugangsdaten und offenen Anmeldungen. Auch der
                        DAV-Zugriff wird entfernt.
                    </p>
                    <div class="mt-3">
                        <h4>Registrierte Passkeys</h4>
                        <p
                            v-if="passkeys.length === 0"
                            class="form-text"
                        >
                            Für dieses Konto sind keine Passkeys registriert.
                        </p>
                        <ul
                            v-else
                            class="list-group"
                        >
                            <li
                                v-for="passkey in passkeys"
                                :key="passkey.id"
                                class="list-group-item d-flex flex-wrap align-items-center justify-content-between gap-2"
                            >
                                <span>{{ passkey.name }}</span>
                                <span class="d-flex gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary"
                                        @click="renamePasskey(passkey)"
                                    >
                                        Umbenennen
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-sm btn-outline-danger"
                                        @click="revokePasskey(passkey)"
                                    >
                                        Widerrufen
                                    </button>
                                </span>
                            </li>
                        </ul>
                    </div>
                </section>
            </Tab>
            <Tab
                v-if="myUser.isOfficialUser"
                id="permissions"
                :active-tab="activeTab"
            >
                <FormSelectize
                    v-model="myUser.roles"
                    name="roles[]"
                    multiple
                    label="Benutzerrollen"
                    :options="Object.values(roles)"
                    :settings="{ labelField: 'name', searchFields: ['name'] }"
                />
                <hr />
                <FakeTable
                    :columns="[4, 4, 4]"
                    :headers="['Kirchengemeinde', 'Rechte', 'Benachrichtungen']"
                    collapsed-header="Kirchengemeinden"
                    class="border-bottom"
                >
                    <div
                        v-for="city in adminCityList"
                        :key="city.id"
                        class="row p-1 mb-3 border-top"
                    >
                        <div class="col-md-4">
                            {{ city.name }}
                        </div>
                        <div class="col-md-4">
                            <CityPermissionToggle v-model="permissionFor(city.id).permission" />
                        </div>
                        <div class="col-md-4">
                            <FormGroup
                                :id="`subscriptionType${city.id}`"
                                v-slot="field"
                                :input-id="`subscriptionType${city.id}Input`"
                                :label="`Benachrichtigungen für ${city.name}`"
                                class="mb-0"
                            >
                                <select
                                    :id="field.fieldId"
                                    v-model="subscriptionFor(city.id).subscription_type"
                                    class="form-control"
                                    :aria-describedby="field.describedBy || undefined"
                                >
                                    <option value="0">keine Benachrichtigungen</option>
                                    <option value="1">
                                        bei Änderungen an eigenen Gottesdiensten
                                    </option>
                                    <option value="2">
                                        bei Änderungen an allen Gottesdiensten
                                    </option>
                                </select>
                            </FormGroup>
                        </div>
                    </div>
                </FakeTable>
            </Tab>
            <Tab
                v-if="myUser.isOfficialUser"
                id="menu"
                :active-tab="activeTab"
            >
                <p>
                    Hier können im Menü für diese Person einzelne Module an und abgeschaltet werden.
                </p>
                <div
                    v-for="(moduleGroup, moduleGroupTitle) in moduleGroupList"
                    :key="moduleGroupTitle"
                    class="border-bottom"
                >
                    <div
                        v-if="moduleGroupTitle !== 'default'"
                        class="text-bold py-3 border-top mt-3"
                    >
                        {{ moduleGroupTitle }}
                    </div>
                    <div
                        v-for="(module, moduleIndex) in moduleGroup"
                        :key="module.key"
                        class="row module-row p-2"
                        :class="Number(moduleIndex) % 2 ? 'odd' : 'even'"
                    >
                        <div class="col-md-1">
                            <FormCheck
                                label=""
                                :name="'settings[modules][' + module.key + ']'"
                                :model-value="mySettings.modules?.[module.key]"
                                @update:model-value="setModuleSetting(module.key, $event)"
                            />
                        </div>
                        <div class="col-md-11">
                            <span
                                :class="module.icon"
                                :style="{ color: module.color }"
                            />
                            <span>{{ module.title }}</span>
                        </div>
                    </div>
                </div>
            </Tab>
            <Tab
                v-if="myUser.isOfficialUser"
                id="homescreen"
                :active-tab="activeTab"
            >
                <HomeScreenConfigurationTab
                    :available-tabs="homeScreenTabConfig"
                    :cities="cities"
                    :home-screen-tabs-config="mySettings.homeScreenTabsConfig ?? null"
                    :locations="locations"
                    :ministries="ministries"
                    :settings="mySettings"
                    third-party="1"
                    :module-groups="moduleGroupList"
                />
            </Tab>
            <Tab
                v-if="myUser.isOfficialUser"
                id="settings"
                :active-tab="activeTab"
            >
                <div
                    v-if="!riskTaker"
                    class="alert alert-warning"
                >
                    <p>
                        Auf dieser Seite können <u>alle</u> Benutzereinstellungen bearbeitet werden.
                        Das solltest du nur tun, wenn du wirklich weißt, was du tust.
                    </p>
                    <FormCheck
                        v-model="riskTaker"
                        label="Verstanden, ich weiß, was ich da tue."
                    />
                </div>
                <div
                    v-if="riskTaker"
                    :key="Object.keys(mySettings).length"
                >
                    <FakeTable
                        :columns="[3, 8, 1]"
                        :headers="['Einstellung', 'Inhalt', '']"
                        collapsed-header="Benutzereinstellungen"
                        class="border-bottom"
                    >
                        <div
                            v-for="settingKey in settingsKeys"
                            :key="settingKey"
                            class="row p-1 mb-3 border-top"
                        >
                            <div class="col-md-3">
                                <code class="text-bold">{{ settingKey }}</code>
                            </div>
                            <div class="col-md-7">
                                <div v-if="editSetting === settingKey">
                                    <textarea
                                        class="form-control font-monospace"
                                        rows="5"
                                        :value="JSON.stringify(mySettings[settingKey], null, 2)"
                                        @change="updateJsonSettingFromEvent(settingKey, $event)"
                                    />
                                </div>
                                <VueJsonPretty
                                    v-else
                                    :data="settingValue(settingKey)"
                                    @click="editSetting = settingKey"
                                />
                            </div>
                            <div class="col-md-1 text-end">
                                <NavButton
                                    type="danger"
                                    icon="mdi mdi-delete"
                                    force-no-text
                                    force-icon
                                    class="btn-sm pull-right"
                                    title="Einstellung löschen"
                                    @click="mySettings[settingKey] = null"
                                />
                            </div>
                        </div>
                    </FakeTable>
                </div>
            </Tab>
            <Tab
                id="absences"
                :active-tab="activeTab"
            >
                <FormCheck
                    v-model="myUser.manage_absences"
                    name="manage_absences"
                    label="Urlaub für diesen Benutzer verwalten"
                />
                <div v-if="myUser.manage_absences">
                    <FormCheck
                        v-model="myUser.show_vacations_with_services"
                        name="show_absences_with_services"
                        label="Urlaub im Gottesdienstplaner anzeigen"
                    />
                    <FormCheck
                        v-model="myUser.needs_replacement"
                        name="needs_replacement"
                        label="Urlaubsvertretung benötigt"
                    />
                    <hr />
                    <legend>Genehmigungsprozess</legend>
                    <p>
                        Wenn die folgenden Felder ausgefüllt sind, durchläuft ein Abwesenheitsantrag
                        dieser Person zuerst
                        <a
                            :href="`${manualBaseUrl}/urlaubsplan/`"
                            target="_blank"
                            >einen Genehmigungsprozess</a
                        >.
                    </p>
                    <PeopleSelect
                        v-model="myUser.vacation_admins"
                        label="Urlaub muss durch eine der folgenden Personen geprüft werden"
                        :people="users"
                    />
                    <PeopleSelect
                        v-model="myUser.vacation_approvers"
                        label="Urlaub muss durch eine der folgenden Personen genehmigt werden"
                        :people="users"
                    />
                    <FormSelectize
                        v-if="!myUser['isPastorOrDeacon']"
                        v-model="myUser.visible_pools"
                        name="visible_pools[]"
                        multiple
                        label="Pfarrer:innen aus diesen Pools im Urlaubsplaner anzeigen"
                        help="Diese Zuordnung gilt zusätzlich zur normalen Pool-Mitgliedschaft und steuert nur die Sichtbarkeit für Benutzer:innen mit der Berechtigung pfarrer_urlaub_lesen."
                        :options="pools"
                        :settings="{ labelField: 'name', searchFields: ['name'] }"
                    />
                </div>
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import { router } from '@inertiajs/vue3'
import TabHeaders from '../../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../../components/Ui/tabs/tabs.vue'
import Tab from '../../../components/Ui/tabs/tab.vue'
import FormInput from '../../../components/Ui/forms/FormInput.vue'
import FormTextarea from '../../../components/Ui/forms/FormTextarea.vue'
import FormImageAttacher from '../../../components/Ui/forms/FormImageAttacher.vue'
import FormCheck from '../../../components/Ui/forms/FormCheck.vue'
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import NavButton from '../../../components/Ui/buttons/NavButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FakeTable from '../../../components/Ui/FakeTable.vue'
import CityPermissionToggle from '../../../components/Ui/elements/Person/CityPermissionToggle.vue'
import FormGroup from '../../../components/Ui/forms/FormGroup.vue'
import TwoFactorRecoveryPanel from './TwoFactorRecoveryPanel.vue'
import ManualLoginLinkControl from './ManualLoginLinkControl.vue'
import PeopleSelect from '../../../components/Ui/elements/PeopleSelect.vue'
import HomeScreenConfigurationTab from '../../../components/Profile/Tabs/HomeScreenConfigurationTab.vue'
import VueJsonPretty from 'vue-json-pretty'
import 'vue-json-pretty/lib/styles.css'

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

/** @typedef {{ id: number | string, name?: string }} AdminCityEntry */
/** @typedef {{ createdAt: string, actor: { name: string, id: number | string }, supportReference: string }} RecoveryHistoryEntry */
/** @typedef {{ key: string, icon?: string, color?: string, title?: string }} ModuleEntry */
/** @typedef {{ type: string, title?: string, description?: string, config?: Record<string, unknown>, configVisible?: boolean, [key: string]: unknown }} AvailableHomeScreenTab */

/**
 * Reduziert Auswahlwerte auf ihre Kennungen.
 *
 * @param {Array<number | string | { id: number | string }> | null | undefined} records Benutzer, Rollen oder Kirchengemeinden.
 * @returns {Array<number | string>} Kennungen der übergebenen Datensätze.
 */
function toIds(records) {
    /** @type {Array<number | string>} */
    const ids = []
    ;(records || []).forEach((record) => {
        if (record && !isNaN(Number(record))) {
            ids.push(/** @type {number | string} */ (record))
        } else if (record && typeof record === 'object' && record.id) {
            ids.push(record.id)
        }
    })
    return ids
}

export default {
    name: 'UserEditor',
    components: {
        HomeScreenConfigurationTab,
        PeopleSelect,
        FormGroup,
        TwoFactorRecoveryPanel,
        ManualLoginLinkControl,
        CityPermissionToggle,
        FakeTable,
        FormSelectize,
        NavButton,
        SaveButton,
        FormCheck,
        FormImageAttacher,
        FormTextarea,
        FormInput,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
        VueJsonPretty,
    },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        adminCities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        homescreen: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        roles: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        parishes: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        users: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        activeTab: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: null,
        },
        subscriptions: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        settings: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        availableTabs: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        locations: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        ministries: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        modules: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        pools: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        twoFactorRecovery: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        passkeys: {
            /** @type { import('vue').PropType<Array<{ id: number | string, name: string }>> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    /**
     * Lokale Arbeitsdaten des Benutzer editors.
     *
     * @returns {{
     *   myUser: import('./UserTypes').EditorUser,
     *   cityPermission: Record<string | number, import('./UserTypes').CityPermissionValue>,
     *   mySubscriptions: Record<string | number, import('./UserTypes').SubscriptionValue>,
     *   riskTaker: boolean,
     *   mySettings: import('./UserTypes').UserSettings,
     *   editSetting: string | null,
     *   emailChanged: number
     * }} Lokaler Editorzustand.
     */
    data() {
        /** @type {import('./UserTypes').EditorUser} */
        const myUser = { ...this.user }

        myUser.home_cities = toIds(myUser.home_cities)
        myUser.parishes = toIds(myUser.parishes)
        myUser.roles = toIds(myUser.roles)
        myUser.cities = toIds(myUser.cities)
        myUser.writable_cities = toIds(myUser.writable_cities)
        myUser.admin_cities = toIds(myUser.admin_cities)
        myUser.vacation_admins = toIds(myUser.vacation_admins)
        myUser.vacation_approvers = toIds(myUser.vacation_approvers)
        myUser.visible_pools = toIds(myUser.visible_pools)

        const raw = this.settings
        // Normalize: treat null/undefined/[] as "no settings"
        /** @type {import('./UserTypes').UserSettings} */
        let mySettings = raw && !Array.isArray(raw) && typeof raw === 'object' ? { ...raw } : {}
        // create empty settings for new users
        mySettings = {
            homeScreen: 'homescreen:configurable',
            homeScreenConfig: {
                wizardButtons: false,
                showReplacements: false,
            },
            homeScreenTabsConfig: {
                tabs: [],
            },
            ...mySettings,
        }

        mySettings.homeScreen = mySettings.homeScreen || 'homescreen:configurable'
        mySettings.homeScreenConfig = mySettings.homeScreenConfig || {}
        mySettings.homeScreenConfig.wizardButtons =
            mySettings.homeScreenConfig.wizardButtons || false
        mySettings.homeScreenConfig.showReplacements =
            mySettings.homeScreenConfig.wizardButtons || false
        mySettings.homeScreenTabsConfig = mySettings.homeScreenTabsConfig || { tabs: [] }

        // create empty modules setting
        if (undefined === mySettings.modules) {
            mySettings.modules = {}
            for (const group in this.modules) {
                /** @type {Array<{ key: string }>} */
                const groupModules = /** @type {Array<{ key: string }>} */ (
                    /** @type {unknown} */ (this.modules[group] ?? [])
                )
                groupModules.forEach((module) => {
                    if (mySettings.modules) mySettings.modules[module.key] = 1
                })
            }
        }

        /** @type {Record<string | number, import('./UserTypes').CityPermissionValue>} */
        const cityPermission = {}
        /** @type {Array<{ id: number | string }>} */
        const adminCities = this.adminCities || []
        adminCities.forEach((city) => {
            cityPermission[city.id] = { permission: 'n' }
            myUser.cities?.forEach((thisCity) => {
                if (String(thisCity) === String(city.id)) {
                    cityPermission[/** @type {string | number} */ (thisCity)] = {
                        permission: 'r',
                    }
                }
            })
            myUser.writable_cities?.forEach((thisCity) => {
                if (String(thisCity) === String(city.id)) {
                    cityPermission[/** @type {string | number} */ (thisCity)] = {
                        permission: 'w',
                    }
                }
            })
            myUser.admin_cities?.forEach((thisCity) => {
                if (String(thisCity) === String(city.id)) {
                    cityPermission[/** @type {string | number} */ (thisCity)] = {
                        permission: 'a',
                    }
                }
            })
        })

        /** @type {Record<string | number, import('./UserTypes').SubscriptionValue>} */
        const mySubscriptions = {}
        /** @type {Array<{ city_id: number | string, subscription_type: number | string }>} */
        const subscriptions = this.subscriptions || []
        subscriptions.forEach((subscription) => {
            mySubscriptions[subscription.city_id] = subscription
        })

        adminCities.forEach((city) => {
            mySubscriptions[city.id] = mySubscriptions[city.id] || { subscription_type: 0 }
        })

        return {
            myUser,
            cityPermission,
            mySubscriptions,
            riskTaker: false,
            mySettings,
            editSetting: /** @type {string | null} */ (null),
            emailChanged: 0,
        }
    },
    computed: {
        /**
         * Stellt die Admin-Kirchengemeinden in einer konkret typisierten Form bereit.
         *
         * @returns {AdminCityEntry[]} Kirchengemeinden mit Verwaltungsrechten.
         */
        adminCityList() {
            return /** @type {AdminCityEntry[]} */ (/** @type {unknown} */ (this.adminCities))
        },
        /**
         * Stellt die Modulgruppen in einer konkret typisierten Form bereit.
         *
         * @returns {Record<string, ModuleEntry[]>} Gruppen der schaltbaren Module.
         */
        moduleGroupList() {
            return /** @type {Record<string, ModuleEntry[]>} */ (
                /** @type {unknown} */ (this.modules)
            )
        },
        /**
         * Stellt die verfügbaren Startseiten-Reiter für die Konfiguration bereit.
         *
         * @returns {Record<string, AvailableHomeScreenTab>} Reiterkonfiguration.
         */
        homeScreenTabConfig() {
            return /** @type {Record<string, AvailableHomeScreenTab>} */ (
                /** @type {unknown} */ (this.availableTabs)
            )
        },
        /**
         * Normalisiert die Angaben zur Zwei-Faktor-Wiederherstellung.
         *
         * @returns {{ canRecover: boolean, history: RecoveryHistoryEntry[], unavailableReason: string | null }} Aufbereitete Wiederherstellungsdaten.
         */
        twoFactorRecoveryState() {
            const recovery = this.twoFactorRecovery
            const rawHistory = recovery['history']
            const rawReason = recovery['unavailableReason']
            return {
                canRecover: recovery['canRecover'] === true,
                history: /** @type {RecoveryHistoryEntry[]} */ (
                    Array.isArray(rawHistory) ? rawHistory : []
                ),
                unavailableReason: typeof rawReason === 'string' ? rawReason : null,
            }
        },
        /** Determine whether the current Super-Admin may manage this account. */
        canManageAccount() {
            const pageProps =
                /** @type {{ currentUser?: { data?: { id: number | string, isSuperAdmin: boolean } } }} */ (
                    /** @type {unknown} */ (this.$page.props)
                )
            const currentUser = pageProps.currentUser?.data
            return Boolean(
                currentUser?.isSuperAdmin &&
                Number(currentUser.id) !== Number(this.myUser.id) &&
                !this.myUser.isSuperAdmin,
            )
        },
        /** Liefert die Basis-URL des Benutzerhandbuchs ohne abschließende Schrägstriche. */
        manualBaseUrl() {
            const pageProps = /** @type {{ manualBaseUrl?: string }} */ (
                /** @type {unknown} */ (this.$page.props)
            )
            return (pageProps.manualBaseUrl ?? 'https://handbuch.pfarrplaner.de').replace(
                /\/+$/,
                '',
            )
        },
        /** Return user setting keys that currently have a value. */
        settingsKeys() {
            return Object.keys(this.mySettings)
                .sort()
                .filter((key) => this.mySettings[key])
        },
    },
    methods: {
        /**
         * Normalisiert einen Textwert aus den Benutzerdaten für Formulareingaben.
         *
         * @param {unknown} value Rohwert aus dem Benutzereintrag.
         * @returns {string} Darstellbarer Textwert; fehlt der Wert, ein leerer Text.
         */
        formTextValue(value) {
            return value === null || value === undefined ? '' : String(value)
        },
        /**
         * Liefert den Berechtigungseintrag einer Kirchengemeinde und legt ihn bei Bedarf an.
         *
         * @param {number | string} cityId Kennung der Kirchengemeinde.
         * @returns {import('./UserTypes').CityPermissionValue} Berechtigungseintrag.
         */
        permissionFor(cityId) {
            let entry = this.cityPermission[cityId]
            if (!entry) {
                entry = { permission: 'n' }
                this.cityPermission[cityId] = entry
            }
            return entry
        },
        /**
         * Liefert den Benachrichtigungseintrag einer Kirchengemeinde und legt ihn bei Bedarf an.
         *
         * @param {number | string} cityId Kennung der Kirchengemeinde.
         * @returns {import('./UserTypes').SubscriptionValue} Benachrichtigungseintrag.
         */
        subscriptionFor(cityId) {
            let entry = this.mySubscriptions[cityId]
            if (!entry) {
                entry = { subscription_type: 0 }
                this.mySubscriptions[cityId] = entry
            }
            return entry
        },
        /**
         * Submit an account lock or unlock request after confirmation.
         * @param {boolean} locked Whether the account should be locked.
         */
        setAccountLock(locked) {
            const action = locked ? 'sperren' : 'entsperren'
            if (!window.confirm(`Soll dieses Konto wirklich ${action} werden?`)) return
            router.post(
                window.route(locked ? 'user.account.lock' : 'user.account.unlock', [
                    this.myUser.id,
                ]),
                {},
                { onSuccess: this.reloadAccountEditor },
            )
        },
        /** Revoke every passkey registered for this account. */
        revokeAllPasskeys() {
            if (!window.confirm('Alle Passkeys dieses Kontos widerrufen?')) return
            router.delete(window.route('user.passkeys.revoke-all', [this.myUser.id]), {
                onSuccess: this.reloadAccountEditor,
            })
        },
        /** Prompt for a new label and rename one target-account passkey.
         * @param {{ id: number | string, name: string }} passkey Passkey to rename.
         */
        renamePasskey(passkey) {
            const name = window.prompt('Name des Passkeys', passkey.name)?.trim()
            if (!name || name === passkey.name) return

            router.patch(
                window.route('user.passkeys.rename-target', [this.myUser.id, passkey.id]),
                { name },
            )
        },
        /** Confirm and revoke one passkey from the target account.
         * @param {{ id: number | string, name: string }} passkey Passkey to revoke.
         */
        revokePasskey(passkey) {
            if (!window.confirm(`Passkey „${passkey.name}“ widerrufen?`)) return

            router.delete(
                window.route('user.passkeys.destroy-target', [this.myUser.id, passkey.id]),
            )
        },
        /** Remove account access while retaining the person's data. */
        resetAccount() {
            if (!window.confirm('Konto entfernen und alle Zugangsdaten widerrufen?')) return
            router.delete(window.route('user.account.reset', [this.myUser.id]), {
                onSuccess: this.reloadAccountEditor,
            })
        },
        /** Reload account editor data after a security control succeeds. */
        reloadAccountEditor() {
            window.location.reload()
        },
        /**
         * Setzt eine Modul-Einstellung und legt die Einstellungsgruppe bei Bedarf an.
         *
         * @param {string} key Modulkennung.
         * @param {unknown} value Neuer Wert.
         * @returns {void}
         */
        setModuleSetting(key, value) {
            if (!this.mySettings.modules) this.mySettings.modules = {}
            this.mySettings.modules[key] = /** @type {number | boolean} */ (value)
        },
        /**
         * Liefert eine Einstellung als JSON-kompatiblen Wert für die Anzeige.
         *
         * @param {string} key Einstellungskennung.
         * @returns {string | number | boolean | unknown[] | Record<string, unknown> | null} Angezeigter Wert.
         */
        settingValue(key) {
            const value = this.mySettings[key]
            return typeof value === 'string' ||
                typeof value === 'number' ||
                typeof value === 'boolean'
                ? value
                : /** @type {Record<string, unknown> | unknown[] | null} */ (
                      /** @type {unknown} */ (value ?? null)
                  )
        },
        /**
         * Liest den geänderten JSON-Text aus dem Eingabefeld aus.
         *
         * @param {string} key Einstellungskennung.
         * @param {Event} event Änderungsereignis des Textbereichs.
         * @returns {void}
         */
        updateJsonSettingFromEvent(key, event) {
            const target = /** @type {HTMLTextAreaElement | null} */ (event.target)
            if (target) this.updateJsonSetting(key, target.value)
        },
        /**
         * Übernimmt eine gültige JSON-Einstellung.
         *
         * @param {string} key Einstellungskennung.
         * @param {string} jsonText Neuer JSON-Text.
         * @returns {void}
         */
        updateJsonSetting(key, jsonText) {
            try {
                this.mySettings[key] = JSON.parse(jsonText)
            } catch {
                // Keep the last valid value while the user edits JSON.
            }
        },
        saveUser() {
            /** @type {Record<string, string>} */
            const permissions = {}
            for (const city in this.cityPermission) {
                permissions[city] = this.permissionFor(city).permission
            }

            /** @type {Record<string, number | string>} */
            const subscriptions = {}
            for (const city in this.mySubscriptions) {
                subscriptions[city] = this.subscriptionFor(city).subscription_type
            }

            const record = {
                ...this.myUser,
                settings: this.mySettings,
                cityPermissions: this.cityPermission,
                vacation_admins: this.reduceToIds(this.myUser.vacation_admins),
                vacation_approvers: this.reduceToIds(this.myUser.vacation_approvers),
                permissions,
                subscriptions,
            }
            const payload =
                /** @type {Record<string, import('@inertiajs/core').FormDataConvertible>} */ (
                    /** @type {unknown} */ (record)
                )
            if (this.myUser.id) {
                this.$inertia.patch(window.route('user.update', [this.myUser.id]), payload)
            } else {
                this.$inertia.post(window.route('user.store'), payload)
            }
        },
        deleteUser() {
            const name = typeof this.user['name'] === 'string' ? this.user['name'] : ''
            if (
                window.confirm(
                    'Möchtest du ' + name + ' wirklich endgültig und unwiderruflich löschen?',
                )
            ) {
                this.$inertia.delete(window.route('user.destroy', [this.user['id']]))
            }
        },
        /**
         * Reduziert Auswahlwerte auf ihre Kennungen.
         *
         * @param {Array<number | string | { id: number | string }> | null | undefined} records Benutzer, Rollen oder Kirchengemeinden.
         * @returns {Array<number | string>} Kennungen der übergebenen Datensätze.
         */
        reduceToIds(records) {
            return toIds(records)
        },
        /**
         * Entfernt eine Einstellung.
         *
         * @param {string} key Einstellungskennung.
         * @returns {void}
         */
        deleteSetting(key) {
            delete this.mySettings[key]
        },
    },
}
</script>

<style scoped>
.card-header {
    padding-bottom: 0 !important;
    background-color: #fcfcfc;
}

ul.nav.nav-tabs {
    margin-bottom: 0;
    border-bottom-width: 0;
}

.module-row {
    width: 100%;
}

.module-row.even {
    background-color: lightgray;
}
</style>
