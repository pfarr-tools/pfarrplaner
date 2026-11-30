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
    <div class="peopleselect">
        <FormGroup
            :id="myId"
            :name="name"
            :label="label"
            :help="help"
            pre-label="mdi mdi-account"
        >
            <div ref="container">
                <Multiselect
                    :id="myId + 'Input'"
                    :key="personCreatedCounter"
                    :class="{ 'is-invalid': error }"
                    :model-value="myValue"
                    mode="tags"
                    :groups="true"
                    :options="groupedPeople"
                    value-prop="id"
                    label="name"
                    :searchable="true"
                    :filter-results="true"
                    :disabled="disabled"
                    locale="de"
                    :no-results-text="{ de: 'Keine Ergebnisse gefunden', en: 'No results found' }"
                    :no-options-text="{ de: 'Die Liste ist leer', en: 'The list is empty' }"
                    @change="changed"
                    @search-change="searchQuery = $event"
                >
                    <template #tag="{ option, handleTagRemove, disabled: tagDisabled }">
                        <span class="multiselect-tag">
                            <span :class="option.type" />
                            {{ option.name }}
                            <span
                                v-if="!tagDisabled"
                                class="multiselect-tag-remove"
                                @mousedown.prevent="handleTagRemove(option, $event)"
                            >
                                <span class="multiselect-tag-remove-icon" />
                            </span>
                        </span>
                    </template>
                    <template #option="{ option }">
                        <span :class="option.type" />
                        <span class="ms-1">{{ option.name }}</span>
                        <template v-if="option.users && option.users.length">
                            <span class="ms-1 badge bg-dark">{{ option.users.length }}</span>
                            <div>
                                <span
                                    v-for="user in option.users"
                                    :key="user.id"
                                    class="ms-1 badge people-badge"
                                    >{{ user.name }}</span
                                >
                            </div>
                        </template>
                    </template>
                    <template
                        v-if="allowCreate && searchQuery"
                        #afterlist
                    >
                        <div
                            class="create-person-option p-2"
                            style="cursor: pointer"
                            @mousedown.prevent="addPerson(searchQuery)"
                        >
                            <span class="mdi mdi-account-plus" />
                            Neue Person anlegen: <strong>{{ searchQuery }}</strong>
                        </div>
                    </template>
                </Multiselect>
                <small class="form-text text-muted"
                    >Eine oder mehrere Personen (keine Anmerkungen, Notizen, usw.)</small
                >
            </div>
        </FormGroup>
        <Modal
            v-if="showNewPersonModal"
            :title="
                ignoreSearchResults || searchResults.length == 0
                    ? 'Neue Person anlegen'
                    : 'Person übernehmen'
            "
            :allow-close="ignoreSearchResults || searchResults.length == 0"
            close-button-label="Person speichern"
            @close="closeNewPersonModal"
            @cancel="cancelNewPersonModal"
            @shown="newPersonModalShown"
        >
            <div
                v-if="searchingForPerson"
                class="searching-for-person text-muted"
            >
                <div>Bitte warte, Person wird in anderen Kirchengemeinden gesucht...</div>
                <span class="mdi mdi-spin mdi-loading" />
            </div>
            <div v-else>
                <div
                    v-if="searchResults.length > 0 && !ignoreSearchResults"
                    class="search-results"
                >
                    <p>
                        Folgende Person<span v-if="searchResults.length > 1">en</span> wurde<span
                            v-if="searchResults.length > 1"
                            >n</span
                        >
                        bereits im System gefunden
                    </p>
                    <table class="table">
                        <tbody>
                            <tr
                                v-for="(person, personIndex) in searchResults"
                                :key="personIndex"
                            >
                                <td>
                                    <Avatar
                                        :name="displayName(person)"
                                        v-bind="person.image ? { imageSrc: person.image } : {}"
                                    />
                                </td>
                                <td class="text-start">
                                    <div class="text-bold">
                                        {{ displayName(person, true) }}
                                    </div>
                                    <div>
                                        <span class="text-sm">in Kirchengemeinde</span
                                        ><span v-if="(person.city_scopes?.length || 0) > 1">n</span
                                        >:
                                        <div
                                            v-for="scopeCity in person.city_scopes || []"
                                            :key="scopeCity.id"
                                            class="badge bg-light"
                                        >
                                            {{ scopeCity.name }}
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <NavButton
                                        type="primary"
                                        @click="extendPersonScopeAndCloseModal(person)"
                                    >
                                        Diese Person übernehmen
                                    </NavButton>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <hr />
                    <p>
                        <span v-if="searchResults.length > 1"
                            >Die gesuchte Person ist nicht dabei?</span
                        ><span v-else>Das ist nicht die gesuchte Person?</span> Dann kannst du hier
                        eine neue Person anlegen:
                    </p>
                    <div class="text-end">
                        <button
                            class="btn btn-warning btn-sm"
                            @click.prevent.stop="setIgnoreSearchResults"
                        >
                            Als neue Person anlegen
                        </button>
                    </div>
                </div>
                <div v-if="ignoreSearchResults || searchResults.length == 0">
                    <div
                        v-if="duplicatePerson"
                        class="alert alert-warning"
                    >
                        <p>
                            Diese E-Mailadresse ist bereits der Person
                            <strong>{{ displayName(duplicatePerson, true) }}</strong>
                            zugeordnet.
                        </p>
                        <div class="d-flex gap-2 justify-content-end">
                            <button
                                class="btn btn-primary btn-sm"
                                @click.prevent.stop="useDuplicatePerson"
                            >
                                Diese Person verwenden
                            </button>
                            <button
                                class="btn btn-warning btn-sm"
                                @click.prevent.stop="useAnotherEmail"
                            >
                                Andere E-Mailadresse eingeben
                            </button>
                        </div>
                    </div>
                    <FormInput
                        id="newPersonName"
                        ref="newPersonName"
                        v-model="newPerson.name"
                        name="name"
                        label="Name"
                        :autofocus="true"
                    />
                    <hr />
                    <div class="row">
                        <div class="col-md-2">
                            <FormInput
                                v-model="newPerson.title"
                                name="title"
                                label="Titel"
                                placeholder="z.B. Pfr."
                            />
                        </div>
                        <div class="col-md-5">
                            <FormInput
                                v-model="newPerson.first_name"
                                name="first_name"
                                label="Vorname"
                            />
                        </div>
                        <div class="col-md-5">
                            <FormInput
                                v-model="newPerson.last_name"
                                name="last_name"
                                label="Nachname"
                            />
                        </div>
                    </div>
                    <FormInput
                        ref="newPersonEmail"
                        v-model="newPerson.email"
                        name="email"
                        label="E-Mailadresse"
                        type="email"
                        help="(falls bekannt)"
                    />
                </div>
            </div>
            <template #additional-buttons>
                <button
                    v-if="ignoreSearchResults"
                    class="btn btn-light"
                    @click.prevent.stop="ignoreSearchResults = false"
                >
                    &lt; Zurück zu den Suchergebnissen
                </button>
            </template>
        </Modal>
    </div>
</template>

<script>
const axios = window.axios
import FormGroup from '../forms/FormGroup.vue'
import Multiselect from '@vueform/multiselect'
import '@vueform/multiselect/themes/default.css'
import FormInput from '../forms/FormInput.vue'
import Modal from '../modals/Modal.vue'
import NavButton from '../buttons/NavButton.vue'
import { Avatar } from 'vue3-avatar'
import EventBus from '../../../plugins/EventBus'
import { NewPersonAddedEvent } from '../../../events/NewPersonAddedEvent'
import { uid } from '../../../libraries/uid'
import { resolveApiClient } from '../apiClient.js'

/**
 * @typedef {Object} SelectUser
 * @property {number|string} id Identifier of the user.
 * @property {string} name Displayed name of the user.
 *
 * @typedef {Object} SelectPerson
 * @property {number|string} id Identifier of the person.
 * @property {string} name Displayed name of the person.
 * @property {string} [first_name] First name of the person.
 * @property {string} [last_name] Last name of the person.
 * @property {string} [title] Academic title of the person.
 * @property {string} [email] Email address used for duplicate checks.
 * @property {string} [type] Icon class of the person.
 * @property {string} [category] Group the person belongs to.
 * @property {string} [userString] Concatenated names of team users.
 * @property {string} [image] Avatar image URL.
 * @property {Array<{id: number|string, name: string}>} [city_scopes] Cities the person has access to.
 * @property {SelectUser[]} [users] Users of a team entry.
 *
 * @typedef {Object} SelectTeam
 * @property {number|string} id Identifier of the team.
 * @property {string} name Displayed name of the team.
 * @property {SelectUser[]} users Members of the team.
 *
 * @typedef {Object} NewPersonData
 * @property {string} name Displayed name.
 * @property {string} first_name First name.
 * @property {string} last_name Last name.
 * @property {string} title Academic title.
 * @property {string} email Email address.
 */

let uuid = 0

export default {
    name: 'PeopleSelect',
    components: { NavButton, Modal, FormInput, FormGroup, Multiselect, Avatar },
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        id: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        type: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'text',
        },
        name: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        modelValue: {
            type: null,
            default: undefined,
        },
        value: {
            type: Array,
            /** Ohne übergebene Auswahl ist die Personenliste leer. */
            default: () => [],
        },
        help: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        placeholder: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        error: {
            /** @type {import('vue').PropType<string | null>} */
            type: String,
            default: '',
        },
        people: {
            /** @type {import('vue').PropType<unknown[]>} */
            type: Array,
            required: true,
        },
        includeTeamsFromCity: {
            /** @type {import('vue').PropType<Record<string, unknown>>} */
            type: Object,
            default: null,
        },
        disabled: Boolean,
        teams: {
            type: Array,
            default() {
                return []
            },
        },
        city: {
            /** @type {import('vue').PropType<Record<string, unknown> | null>} */
            type: Object,
            default: null,
        },
        allowCreate: {
            type: Boolean,
            default() {
                return true
            },
        },
    },
    emits: ['input', 'update:modelValue', 'added', 'count'],
    data() {
        const instanceUuid = String(uuid)
        uuid += 1
        /** @type {(number|string)[]} */
        const myValue = []
        /** @type {Record<string, SelectPerson|SelectTeam>} */
        const myPeopleReference = {}
        /** @type {Record<string, SelectTeam>} */
        const myTeamReference = {}
        const pageProps = /** @type {Record<string, {data: SelectPerson}>} */ (this.$page.props)
        const currentUser = /** @type {{data: SelectPerson}} */ (
            /** @type {unknown} */ (pageProps['currentUser'])
        ).data
        /** @type {SelectPerson[]} */
        const myPeople = /** @type {SelectPerson[]} */ (this.people || []).filter(
            (person) => String(person.id) !== String(currentUser.id),
        )
        myPeople.unshift(currentUser)

        const initValRaw = this.modelValue !== undefined ? this.modelValue : this.value
        const initVal = Array.isArray(initValRaw) ? initValRaw : []
        initVal.forEach(function (person) {
            myValue.push(
                isNaN(person)
                    ? /** @type {SelectPerson} */ (person).id
                    : /** @type {number|string} */ (person),
            )
        })

        myPeopleReference[currentUser.id] = {
            id: currentUser.id,
            type: 'mdi mdi-account',
            name: currentUser.name,
            userString: currentUser.name,
            category: 'Ich selbst',
        }

        myPeople.forEach((person) => {
            myPeopleReference[person.id] = person
            person.type = person.type || 'mdi mdi-account'
            if (String(person.id) === String(currentUser.id)) {
                person.category = 'Ich'
            } else {
                person.category = person.category || 'Andere Personen'
            }
            person.userString = person.userString || ''
        })

        const teams = /** @type {SelectTeam[]} */ (this.teams || [])
        teams.forEach((team) => {
            myTeamReference[team.id] = team
            /** @type {SelectPerson} */
            const tempTeam = {
                name: team.name,
                id: 'team:' + team.id,
                type: 'mdi mdi-account-multiple',
                category: 'Teams',
                users: team.users,
                userString: '',
            }
            team.users.forEach((user) => (tempTeam.userString += user.name + ' '))
            myPeople.push(tempTeam)
        })

        return {
            uuid: instanceUuid,
            apiToken: /** @type {{api_token?: string}} */ (currentUser).api_token,
            createCallback: null,
            myId: this.id || '',
            myValue: myValue,
            myPeople: myPeople,
            myPeopleReference: myPeopleReference,
            editing: false,
            clicked: false,
            personCreated: false,
            personCreatedCounter: 0,
            personCreatedData: /** @type {SelectPerson|null} */ (null),
            showNewPersonModal: false,
            searchingForPerson: false,
            searchResults: /** @type {SelectPerson[]} */ ([]),
            ignoreSearchResults: false,
            duplicatePerson: /** @type {SelectPerson|null} */ (null),
            searchQuery: '',
            newPerson: /** @type {NewPersonData} */ ({
                name: '',
                first_name: '',
                last_name: '',
                title: '',
                email: '',
            }),
            myTeamReference: myTeamReference,
        }
    },
    computed: {
        groupedPeople() {
            /** @type {Record<string, SelectPerson[]>} */
            const groups = {}
            const order = ['Ich', 'Ich selbst', 'Andere Personen', 'Teams']
            this.myPeople.forEach((person) => {
                const cat =
                    person.category === 'Personen'
                        ? 'Andere Personen'
                        : person.category || 'Andere Personen'
                if (!groups[cat]) groups[cat] = []
                groups[cat].push(person)
            })
            return order
                .filter((cat) => groups[cat])
                .map((cat) => ({ label: cat, options: groups[cat] }))
        },
    },
    mounted() {
        if (this.myId === '') this.myId = uid()
        EventBus.listen(NewPersonAddedEvent, this.handleGlobalAddNewPersonEvent)
    },
    beforeUnmount() {
        EventBus.remove(NewPersonAddedEvent, this.handleGlobalAddNewPersonEvent)
    },
    methods: {
        /**
         * Expand team selections and emit the selected people.
         *
         * @param {(number|string)[]} newVal Selected identifiers from Multiselect.
         * @returns {void}
         */
        changed(newVal) {
            if (!newVal) newVal = []
            /** @type {SelectPerson[]} */
            const externalValue = []
            /** @type {(number|string)[]} */
            const newVal2 = []

            newVal.forEach((item) => {
                const key = String(item)
                if (isNaN(Number(item)) && key.substr(0, 5) === 'team:') {
                    const users = this.myTeamReference[key.substr(5)]?.users || []
                    users.forEach((user) => {
                        newVal2.push(user.id)
                    })
                } else {
                    newVal2.push(item)
                }
            })

            newVal2.forEach((item) => {
                const reference = this.myPeopleReference[item]
                if (reference) externalValue.push(/** @type {SelectPerson} */ (reference))
            })

            if (this.personCreatedData) this.$emit('added', this.personCreatedData)
            this.$emit('input', externalValue)
            this.$emit('update:modelValue', externalValue)
            this.$emit('count')
            this.personCreatedData = null
            this.myValue = newVal
        },
        /**
         * Check the entered email before creating a new person.
         *
         * @returns {Promise<void>} Resolves after the person was created or a duplicate was shown.
         */
        async closeNewPersonModal() {
            if (this.newPerson.email) {
                const response = await resolveApiClient(this.$api).post(route('api.people.email'), {
                    email: this.newPerson.email,
                })
                if (response.data.person) {
                    this.duplicatePerson = response.data.person
                    this.showNewPersonModal = true
                    return
                }
            }

            this.createNewPerson()
        },
        /**
         * Create the person after the duplicate email check has completed.
         *
         * @returns {void}
         */
        createNewPerson() {
            const component = this
            this.showNewPersonModal = false
            axios
                .post(route('users.add'), { ...this.newPerson, city_id: this.city?.['id'] })
                .then((response) => response.data)
                .then((data) => {
                    data.type = 'mdi mdi-account'
                    data.category = 'Andere Personen'
                    data.userString = ''

                    component.myPeople.push(data)
                    component.myPeopleReference[data.id] = data
                    component.personCreatedData = data
                    component.myValue = [...component.myValue, data.id]
                    component.personCreatedCounter++
                    component.changed(component.myValue)
                    component.personCreated = true
                    EventBus.publish(new NewPersonAddedEvent(this.uuid, data))
                })
        },
        /**
         * Select the existing person found by the email check.
         *
         * @returns {void}
         */
        useDuplicatePerson() {
            if (!this.duplicatePerson) return
            this.extendPersonScopeAndCloseModal(this.duplicatePerson)
            this.duplicatePerson = null
        },
        /**
         * Dismiss the duplicate warning and keep editing the email field.
         *
         * @returns {void}
         */
        useAnotherEmail() {
            this.duplicatePerson = null
            this.$nextTick(() => {
                const emailInput = /** @type {{$el?: HTMLElement}|undefined} */ (
                    this.$refs['newPersonEmail']
                )
                emailInput?.$el?.focus()
            })
        },
        cancelNewPersonModal() {
            this.showNewPersonModal = false
        },
        /**
         * Activate an existing person for the configured city and select it.
         *
         * @param {SelectPerson} person Person found by the email check.
         * @returns {void}
         */
        extendPersonScopeAndCloseModal(person) {
            this.showNewPersonModal = false
            if (this.city) {
                resolveApiClient(this.$api).post(
                    route('api.people.activate', {
                        user: person.id,
                        city: this.city['id'],
                    }),
                )
            }
            person.type = 'mdi mdi-account'
            person.category = 'Andere Personen'
            person.userString = ''
            this.myPeople.push(person)
            this.personCreatedData = person
            this.myPeopleReference[person.id] = person
            this.myValue = [...this.myValue, person.id]
            this.personCreatedCounter++
            this.changed(this.myValue)
            this.personCreated = true
            EventBus.publish(new NewPersonAddedEvent(this.uuid, person))
        },
        newPersonModalShown() {},
        /**
         * Build the display name of a person.
         *
         * @param {SelectPerson} person Person to describe.
         * @param {boolean} showTitle Whether the title should be included.
         * @returns {string} Display name.
         */
        displayName(person, showTitle = false) {
            const n = showTitle ? (person.title ? person.title + ' ' : '') : ''
            return (
                n +
                (person.first_name && person.last_name
                    ? person.first_name + ' ' + person.last_name
                    : person.name)
            )
        },
        /**
         * Prepare the new person modal for a free-text entry.
         *
         * @param {string} item Name entered by the user.
         * @returns {void}
         */
        addPerson(item) {
            const tmp = item.split(' ')
            const firstName = tmp[0] ?? ''
            const lastName = tmp[1]
            this.newPerson = {
                name: item,
                first_name: lastName ? firstName.trim() : '',
                last_name: lastName ? lastName.trim() : firstName,
                title: '',
                email: '',
            }
            this.ignoreSearchResults = false
            this.searchingForPerson = true
            this.showNewPersonModal = true
            this.searchResults = []
            resolveApiClient(this.$api)
                .post(
                    route('api.people.search', {
                        searchString: item,
                    }),
                )
                .then((response) => {
                    this.searchResults = response.data
                    this.searchingForPerson = false
                })
        },
        setIgnoreSearchResults() {
            if (
                confirm(
                    'Willst du wirklich die Suchergebnisse ignorieren und stattdessen eine neue Person anlegen? Das solltest du nur tun, wenn du sicher bist, dass die von dir gemeinte Person nicht in der Liste der Suchergebnisse vorhanden ist.',
                )
            ) {
                this.ignoreSearchResults = true
            }
        },
        /**
         * Add a person created in another component to the local selection.
         *
         * @param {{origin: string, person: SelectPerson}} e Global event payload.
         * @returns {void}
         */
        handleGlobalAddNewPersonEvent(e) {
            if (e.origin === this.uuid) return
            const person = {
                ...e.person,
                category:
                    e.person.category === 'Personen'
                        ? 'Andere Personen'
                        : e.person.category || 'Andere Personen',
            }
            this.myPeople.push(person)
            this.myPeopleReference[person.id] = person
        },
    },
}
</script>

<style scoped>
.peopleselect-placeholder {
    width: 100%;
    min-height: 2.2rem;
    border: 1px solid #ced4da;
    border-radius: 0;
    padding: 0.2rem 0.75rem;
}

.people-badge {
    background-color: #efefef !important;
    font-size: inherit;
    font-weight: normal;
    margin: 0 3px 3px 0;
}

.searching-for-person {
    min-height: 50vh;
    vertical-align: middle;
    text-align: center;
}

.search-results {
    width: 100%;
    height: 50%;
    overflow-y: scroll;
}

.create-person-option:hover {
    background-color: #f3f4f6;
}
</style>
