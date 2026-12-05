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
    <admin-layout title="Mein Profil">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                title="Profil speichern"
                @click="saveProfile"
            >
                <span class="d-inline d-md-none mdi mdi-content-save" />
                <span class="d-none d-md-inline">Speichern</span>
            </button>
        </template>
        <template #tab-headers>
            <TabHeaders>
                <TabHeader
                    id="profile"
                    title="Profil"
                    :active-tab="activeTab"
                />
                <TabHeader
                    id="security"
                    title="Sicherheit"
                    :active-tab="activeTab"
                />
                <TabHeader
                    id="subscriptions"
                    title="E-Mailbenachrichtigungen"
                    :active-tab="activeTab"
                />
                <TabHeader
                    id="homeScreenConfiguration"
                    title="Startseite"
                    :active-tab="activeTab"
                />
                <TabHeader
                    id="calendars"
                    title="Verbundene Kalender"
                    :active-tab="activeTab"
                    :count="calendarConnections.length"
                    :disabled="userEmail.slice(-8) != '@elkw.de'"
                    disabled-title="Diese Funktion ist nur für Benutzer mit einem ELKW-Konto verfügbar."
                />
                <TabHeader
                    id="externalContent"
                    title="Externe Inhalte"
                    :active-tab="activeTab"
                />
                <TabHeader
                    id="bibleTranslation"
                    title="Bibelübersetzung"
                    :active-tab="activeTab"
                />
            </TabHeaders>
        </template>
        <Tabs>
            <Tab
                id="profile"
                :active-tab="activeTab"
            >
                <ProfileTab :user="user" />
            </Tab>
            <Tab
                id="security"
                :active-tab="activeTab"
            >
                <SecurityTab
                    :user="user"
                    :two-factor-enabled="twoFactorEnabled"
                    :two-factor-pending="twoFactorPending"
                    :passkeys="passkeys"
                />
            </Tab>
            <Tab
                id="subscriptions"
                :active-tab="activeTab"
            >
                <SubscriptionsTab
                    :cities="cities"
                    :subscriptions="subscriptions"
                />
            </Tab>
            <Tab
                id="homeScreenConfiguration"
                :active-tab="activeTab"
            >
                <HomeScreenConfigurationTab
                    :available-tabs="typedAvailableTabs"
                    :cities="cities"
                    :home-screen-tabs-config="myHomeScreenTabsConfig"
                    :locations="locations"
                    :ministries="ministries"
                    :settings="settings"
                />
            </Tab>
            <Tab
                id="calendars"
                :active-tab="activeTab"
            >
                <CalendarConnectionsTab
                    :user="user"
                    :calendar-connections="typedCalendarConnections"
                />
            </Tab>
            <Tab
                id="externalContent"
                :active-tab="activeTab"
            >
                <ExternalContentTab :user="editedUser" />
            </Tab>
            <Tab
                id="bibleTranslation"
                :active-tab="activeTab"
            >
                <BibleTranslationTab
                    :available-versions="bibleVersions"
                    :model-value="myBibleTranslation"
                    @update:model-value="myBibleTranslation = $event"
                />
            </Tab>
        </Tabs>
    </admin-layout>
</template>

<script>
import TabHeaders from '../../components/Ui/tabs/tabHeaders.vue'
import TabHeader from '../../components/Ui/tabs/tabHeader.vue'
import Tabs from '../../components/Ui/tabs/tabs.vue'
import Tab from '../../components/Ui/tabs/tab.vue'
import ProfileTab from '../../components/Profile/Tabs/ProfileTab.vue'
import SecurityTab from '../../components/Profile/Tabs/SecurityTab.vue'
import CalendarConnectionsTab from '../../components/Profile/Tabs/CalendarConnectionsTab.vue'
import SubscriptionsTab from '../../components/Profile/Tabs/SubscriptionsTab.vue'
import HomeScreenConfigurationTab from '../../components/Profile/Tabs/HomeScreenConfigurationTab.vue'
import ExternalContentTab from '../../components/Profile/Tabs/ExternalContentTab.vue'
import BibleTranslationTab from '../../components/Profile/Tabs/BibleTranslationTab.vue'

/**
 * Vollständige Tab-Konfiguration des Startbildschirms.
 *
 * @typedef {{ tabs: unknown[], [key: string]: unknown }} HomeScreenTabsConfig
 */

/**
 * Konfiguration eines einzelnen Startseitenreiters.
 *
 * @typedef {{ type: string, config?: Record<string, unknown>, configVisible?: boolean, [key: string]: unknown }} HomeScreenTab
 */

/**
 * Stellt sicher, dass die Startseitenkonfiguration eine Reiterliste enthält.
 *
 * @param {unknown} config Rohwert aus den Inertia-Props.
 * @returns {HomeScreenTabsConfig} Normalisierte Tab-Konfiguration.
 */
function normalizeHomeScreenTabsConfig(config) {
    if (!config || typeof config !== 'object' || Array.isArray(config)) {
        return { tabs: [] }
    }

    const source = /** @type {Record<string, unknown>} */ (config)
    if (!Array.isArray(source['tabs'])) {
        source['tabs'] = []
    }

    return /** @type {HomeScreenTabsConfig} */ (source)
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

export default {
    name: 'ProfileEditor',
    components: {
        BibleTranslationTab,
        ExternalContentTab,
        HomeScreenConfigurationTab,
        SubscriptionsTab,
        CalendarConnectionsTab,
        SecurityTab,
        ProfileTab,
        Tab,
        Tabs,
        TabHeader,
        TabHeaders,
    },
    props: {
        tab: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        calendarConnections: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        subscriptions: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
        availableTabs: {
            /** @type {import('vue').PropType<unknown[] | Record<string, unknown> | null>} */
            type: [Array, Object],
            default: emptyArrayDefault,
        },
        homeScreenTabsConfig: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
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
        settings: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: emptyObjectDefault,
        },
        twoFactorEnabled: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        twoFactorPending: {
            /** @type {import('vue').PropType<boolean>} */
            type: Boolean,
            default: false,
        },
        passkeys: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            default: emptyArrayDefault,
        },
    },
    data() {
        const pageProps = /** @type {{bible?: {versions?: string[]}}} */ (this.$page.props)
        const versions = pageProps.bible?.versions ?? []
        const configured = this.settings['bibleTranslation']

        return {
            activeTab: this.tab || 'profile',
            editedUser: this.user,
            myHomeScreenTabsConfig: normalizeHomeScreenTabsConfig(this.homeScreenTabsConfig),
            myBibleTranslation:
                typeof configured === 'string' && versions.includes(configured)
                    ? configured
                    : (versions[0] ?? ''),
        }
    },
    computed: {
        /**
         * Liefert die konfigurierten Bibelübersetzungen aus den Inertia-Props.
         *
         * @returns {string[]} Schlüssel der verfügbaren Übersetzungen.
         */
        bibleVersions() {
            const pageProps = /** @type {{bible?: {versions?: string[]}}} */ (this.$page.props)

            return pageProps.bible?.versions ?? []
        },
        /**
         * Liefert die verfügbaren Startseitenreiter mit konkretem Reitertyp.
         *
         * @returns {Record<string, HomeScreenTab>} verfügbare Startseitenreiter.
         */
        typedAvailableTabs() {
            return /** @type {Record<string, HomeScreenTab>} */ (
                /** @type {unknown} */ (this.availableTabs)
            )
        },
        /**
         * E-Mail-Adresse des angemeldeten Benutzers.
         *
         * @returns {string} E-Mail-Adresse.
         */
        userEmail() {
            return typeof this.user['email'] === 'string' ? this.user['email'] : ''
        },
        /**
         * Kalenderverbindungen mit den Feldern, die die Anzeige erwartet.
         *
         * @returns {{ id: number, title?: string, uri?: string }[]} Kalenderverbindungen.
         */
        typedCalendarConnections() {
            return /** @type {{ id: number, title?: string, uri?: string }[]} */ (
                /** @type {unknown} */ (
                    this.calendarConnections.filter(
                        (connection) =>
                            connection &&
                            typeof connection === 'object' &&
                            !Array.isArray(connection),
                    )
                )
            )
        },
    },
    methods: {
        saveProfile() {
            const settings = { ...this.settings }
            if (this.bibleVersions.length > 0)
                settings['bibleTranslation'] = this.myBibleTranslation

            const result = {
                email: this.user['email'],
                first_name: this.user['first_name'],
                last_name: this.user['last_name'],
                office: this.user['office'],
                address: this.user['address'],
                phone: this.user['phone'],
                subscriptions: this.subscriptions,
                homeScreenTabsConfig: this.myHomeScreenTabsConfig,
                settings,
                own_website: this.user['own_website'],
                own_podcast_title: this.user['own_podcast_title'],
                own_podcast_url: this.user['own_podcast_url'],
                own_podcast_spotify: this.user['own_podcast_spotify'],
                own_podcast_itunes: this.user['own_podcast_itunes'],
            }
            this.$inertia.patch(
                window.route('user.profile.save'),
                /** @type {Record<string, import('@inertiajs/core').FormDataConvertible>} */ (
                    /** @type {unknown} */ (result)
                ),
            )
        },
    },
}
</script>

<style scoped></style>
