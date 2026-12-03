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
    <div class="home-tab">
        <IconBlock icon="mdi mdi-calendar">
            <div class="row">
                <div
                    class="mb-2"
                    :class="hasKonfiAppKey ? 'col-md-4' : 'col-md-8'"
                >
                    <FormSelectize
                        v-model="myService.event_class"
                        label="Typ der Veranstaltung"
                        :options="[
                            { id: 'service', name: 'Gottesdienst' },
                            { id: 'event', name: 'Andere Veranstaltung' },
                        ]"
                    />
                </div>
                <div class="col-md-4 pt-md-4">
                    <FormCheck
                        v-model="myService.hidden"
                        name="hidden"
                        label="Diese Veranstaltung in öffentlichen Listen nicht anzeigen."
                    />
                </div>
                <div
                    v-if="hasKonfiAppKey"
                    class="col-md-4"
                >
                    <KonfiAppEventTypeSelect
                        v-model="myService.konfiapp_event_type"
                        name="konfiapp_event_type"
                        label="Veranstaltungsart in der KonfiApp"
                        :city="myService.city"
                        :help="
                            konfiappEventQr
                                ? 'Ein QR-Code mit der ID ' + konfiappEventQr + ' wurde angelegt.'
                                : 'Es wurde noch kein QR-Code angelegt.'
                        "
                    />
                </div>
            </div>
            <div v-if="myService.event_class != 'service'">
                <hr />
                <FormInput
                    v-model="myService.title"
                    name="title"
                    label="Titel der Veranstaltung"
                    :required="true"
                    help="z.B. für öffentliche Listen"
                />
            </div>
        </IconBlock>
        <IconBlock icon="mdi mdi-clock">
            <div
                v-if="myService.event_class == 'service'"
                class="row"
            >
                <div
                    :key="'startTime_' + myService.is_allday + endTimeUpdated"
                    class="col-md-4"
                >
                    <FormDatePicker
                        v-model="myService.date"
                        label="Datum und Uhrzeit"
                        :config="myDateTimePickerConfig"
                        iso-date
                        @input="adjustEndTime"
                    />
                </div>
                <div class="col-md-4">
                    <PropriumSelect
                        v-model="myService.alt_proprium"
                        label="Zugehöriges Proprium"
                        :liturgy-info="liturgyInfo"
                    />
                </div>
            </div>
            <div
                v-else
                class="row"
            >
                <div class="col-md-8">
                    <FormGroup label="Zeitraum">
                        <VueDatePicker
                            :model-value="eventDateRange"
                            range
                            multi-calendars
                            :locale="dpLocale"
                            :formats="{
                                input: myService.is_allday ? 'dd.MM.yyyy' : 'dd.MM.yyyy HH:mm',
                            }"
                            :enable-time-picker="!myService.is_allday"
                            :text-input-options="{
                                format: myService.is_allday ? 'dd.MM.yyyy' : 'dd.MM.yyyy HH:mm',
                            }"
                            text-input
                            auto-apply
                            @update:model-value="setEventDateRange"
                        />
                    </FormGroup>
                </div>
                <div class="col-md-4 pt-md-4">
                    <FormCheck
                        v-model="myService.is_allday"
                        label="Ganztägige Veranstaltung"
                        class="mb-md-2"
                        @input="adjustAllDay"
                    />
                </div>
            </div>
        </IconBlock>
        <IconBlock icon="mdi mdi-map-marker">
            <div class="row">
                <div class="col-md-4">
                    <LocationSelect
                        v-if="!locationUpdating"
                        :key="
                            myLocation && typeof myLocation === 'object'
                                ? myLocation.id
                                : (myLocation ?? '')
                        "
                        name="location_id"
                        label="Ort"
                        :value="myLocation"
                        :locations="locations"
                        return-object
                        @set-location="setLocation"
                    />
                </div>
                <div class="col-md-4">
                    <FormSelectize
                        v-model="myService.controlled_access"
                        name="controlled_access"
                        :options="controlledAccessOptions"
                        label="Zugangsbeschränkung"
                    />
                </div>
                <div class="col-md-4">
                    <FormSelectize
                        v-model="myService.related_cities"
                        name="related_cities[]"
                        label="Auch in folgenden Kirchengemeinden anzeigen"
                        :options="relatableCities"
                        multiple
                    />
                </div>
            </div>
        </IconBlock>
        <IconBlock
            v-if="myService.event_class == 'service'"
            icon="mdi mdi-cross"
        >
            <div class="row mb-2">
                <div class="col-md-4">
                    <FormCheck
                        v-model="myService.baptism"
                        name="baptism"
                        label="Dies ist ein Taufgottesdienst."
                    />
                </div>
                <div class="col-md-4">
                    <FormCheck
                        v-model="myService.eucharist"
                        name="eucharist"
                        label="Dies ist ein Abendmahlsgottesdienst."
                    />
                </div>
            </div>
        </IconBlock>
        <IconBlock icon="mdi mdi-text">
            <div class="row">
                <div
                    v-if="myService.event_class == 'service'"
                    class="col-md-6"
                >
                    <FormInput
                        v-model="myService.title"
                        name="title"
                        :label="
                            myService.event_class == 'service'
                                ? 'Abweichender Titel'
                                : 'Titel der Veranstaltung'
                        "
                        :required="myService.event_class != 'service'"
                        help="z.B. für öffentliche Listen"
                    />
                </div>
                <div :class="myService.event_class == 'service' ? 'col-md-6' : 'col-md-12'">
                    <FormInput
                        v-model="myService.description"
                        name="description"
                        label="Kurzbeschreibung"
                        help="Wird als Beschreibung in öffentlichen Listen angezeigt"
                    />
                </div>
            </div>
            <FormTextarea
                v-model="myService.internal_remarks"
                name="internal_remarks"
                label="Interne Anmerkungen"
                help="Diese Anmerkungen werden nirgends veröffentlicht, sondern sind nur hier zu sehen."
                pre-label="eye-slash"
            />
            <div class="row">
                <div class="col-md-6">
                    <TagSelect
                        v-model="myService.tags"
                        name="tags"
                        label="Kennzeichnungen"
                        help="Kennzeichnungen z.B. für den Gemeindebrief"
                        :tags="tags"
                    />
                </div>
                <div class="col-md-6">
                    <ServiceGroupSelect
                        v-model="myService.service_groups"
                        name="service_groups"
                        label="Diese Veranstaltung gehört zu folgenden Gruppen"
                        help="Gruppen z.B. für den Gemeindebrief"
                        :service-groups="serviceGroups"
                    />
                </div>
            </div>
            <div v-if="myService.event_class == 'service'">
                <hr />
                <div
                    v-if="hasAnnouncements"
                    class="alert alert-warning"
                >
                    <b>Bitte beachte:</b> Diesem Gottesdienst wurde eine Datei namens "Bekanntgaben"
                    angehängt. Diese überschreibt die automatisch erstellten Bekanntmachungen.
                    Änderungen an diesem Feld werden daher möglicherweise nicht berücksichtigt.
                </div>
                <FormTextarea
                    v-model="myService.announcements"
                    name="announcements"
                    label="Zusätzliche Bekanntgaben"
                    help="Bekanntgaben, die über die automatisch erstellte Terminliste hinausgehen."
                />
            </div>
        </IconBlock>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import LocationSelect from '../../Ui/elements/LocationSelect.vue'
import FormCheck from '../../Ui/forms/FormCheck.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormSelectize from '../../Ui/forms/FormSelectize.vue'
import KonfiAppEventTypeSelect from '../../Ui/elements/KonfiAppEventTypeSelect.vue'
import FormGroup from '../../Ui/forms/FormGroup.vue'
import TagSelect from '../../Ui/elements/TagSelect.vue'
import ServiceGroupSelect from '../../Ui/elements/ServiceGroupSelect.vue'
import FormDatePicker from '../../Ui/forms/FormDatePicker.vue'
import PropriumSelect from '../PropriumSelect.vue'
import IconBlock from '../IconBlock.vue'
import { VueDatePicker } from '@vuepic/vue-datepicker'
import * as dateFnsLocales from 'date-fns/locale'

/**
 * Gottesdienst mit den Feldern, die der Startbildschirm des Editors bearbeitet.
 *
 * @typedef {{
 *     city: { id: number | string, hasKonfiAppKey?: boolean, [key: string]: unknown },
 *     city_id?: number | string | null,
 *     event_class: string,
 *     hidden?: boolean | number | null,
 *     konfiapp_event_type: string | number | Record<string, unknown> | null,
 *     konfiapp_event_qr?: string | null,
 *     title: string | null,
 *     is_allday?: boolean | number | null,
 *     date: string | number | null,
 *     end?: string | Date | null,
 *     alt_proprium: string | number | null,
 *     controlled_access?: string | number | null,
 *     related_cities?: unknown[],
 *     baptism?: boolean | number | null,
 *     eucharist?: boolean | number | null,
 *     description: string | null,
 *     internal_remarks?: string | null,
 *     tags: unknown[],
 *     service_groups: unknown[],
 *     announcements?: string | null,
 *     location?: unknown,
 *     special_location?: string | null,
 *     location_id?: number | string | null,
 *     attachments?: import('../types').ServiceAttachment[],
 *     [key: string]: unknown
 * }} HomeService
 */

/** @typedef {{ id: number | string, name?: string, [key: string]: unknown } | string | null} HomeLocation */

export default {
    name: 'HomeTab',
    components: {
        VueDatePicker,
        IconBlock,
        PropriumSelect,
        FormDatePicker,
        ServiceGroupSelect,
        TagSelect,
        FormGroup,
        KonfiAppEventTypeSelect,
        LocationSelect,
        FormInput,
        FormCheck,
        FormSelectize,
        FormTextarea,
    },
    props: {
        service: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            required: true,
        },
        locations: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        tags: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        serviceGroups: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        cities: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        liturgyInfo: {
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const myService = /** @type {HomeService} */ (/** @type {unknown} */ (this.service))
        /** @type {import('../types').ServiceCity[]} */
        const relatableCities = []
        const cities = /** @type {import('../types').ServiceCity[]} */ (this.cities)
        cities.forEach((city) => {
            if (String(city.id) !== String(myService.city_id)) relatableCities.push(city)
        })
        myService.event_class = myService.event_class || 'service'
        return {
            myService,
            myLocation: /** @type {HomeLocation} */ (
                /** @type {unknown} */ (myService.location || myService.special_location)
            ),
            myDatePickerConfig: {
                format: 'DD.MM.YYYY',
                locale: 'de',
                showClear: true,
            },
            locationUpdating: false,
            controlledAccessOptions: [
                { id: 0, name: 'keine Zugangsbeschränkung' },
                { id: 1, name: '3G' },
                { id: 2, name: '2G' },
                { id: 3, name: '2G+' },
                { id: 4, name: 'Schnelltest für alle Besucher' },
                { id: 5, name: 'Schnelltest empfohlen' },
                { id: 6, name: 'Geschlossene Gruppe' },
            ],
            myDateTimePickerConfig: {
                locale: 'de',
                format: 'DD.MM.YYYY HH:mm',
                showClear: true,
                sideBySide: true,
            },
            endTimeUpdated: 0,
            relatableCities,
        }
    },
    computed: {
        hasAnnouncements() {
            let found = false
            const attachments = this.myService.attachments || []
            attachments.forEach((attachment) => {
                found = found || attachment.title === 'Bekanntgaben'
            })
            return found
        },
        /**
         * Ob für die Gemeinde des Gottesdienstes ein KonfiApp-Schlüssel hinterlegt ist.
         *
         * @returns {boolean} Wahr, wenn die KonfiApp-Integration konfiguriert ist.
         */
        hasKonfiAppKey() {
            return Boolean(this.myService.city?.hasKonfiAppKey)
        },
        /**
         * Liefert die Kennung des bereits angelegten KonfiApp-QR-Codes.
         *
         * @returns {string | null} QR-Code-Kennung oder null.
         */
        konfiappEventQr() {
            const qr = this.myService.konfiapp_event_qr
            return typeof qr === 'string' ? qr : null
        },
        dpLocale() {
            return dateFnsLocales.de
        },
        eventDateRange() {
            const start = this.toPickerDate(this.myService.date)
            const end = this.toPickerDate(this.myService.end || this.myService.date)
            if (!start || !end) return null
            return [start, end]
        },
    },
    methods: {
        /**
         * Convert a stored date value into a date for the date picker.
         *
         * @param {string | number | Date | null | undefined} value Stored date value.
         * @returns {Date | null} Parsed date or null for invalid values.
         */
        toPickerDate(value) {
            if (!value) return null
            const parsed = moment(value)
            return parsed.isValid() ? parsed.toDate() : null
        },
        /**
         * Store the selected date range on the service.
         *
         * @param {Date[] | null} range Start and end date from the picker.
         */
        setEventDateRange(range) {
            if (!range || range.length < 2 || !range[0] || !range[1]) return

            const start = moment(range[0])
            const end = moment(range[1])

            if (this.myService.is_allday) {
                this.myService.date = start.startOf('day').toISOString()
                this.myService.end = end.endOf('day').toISOString()
            } else {
                this.myService.date = start.second(0).millisecond(0).toISOString()
                this.myService.end = end.second(0).millisecond(0).toISOString()
                this.ensureEventEndAfterStart()
            }

            this.endTimeUpdated++
        },
        ensureEventEndAfterStart() {
            if (this.myService.event_class === 'service') return
            const start = moment(this.myService.date)
            const end = moment(this.myService.end)

            if (!end.isValid() || end.isBefore(start)) {
                this.myService.end = start.clone().add(1, 'hours').toISOString()
                this.endTimeUpdated++
            }
        },
        /**
         * Apply a location or a free-text venue to the service.
         *
         * @param {HomeLocation | undefined} location Selected location.
         */
        setLocation(location) {
            this.locationUpdating = true
            if (location === null || location === undefined) {
                this.myLocation = null
                this.myService.location_id = null
                this.myService.location = null
                this.myService.special_location = null
            } else if (typeof location === 'object') {
                this.myLocation = location
                this.myService.location_id = location.id
                this.myService.location = location
                this.myService.special_location = null
            } else {
                this.myLocation = location
                this.myService.special_location = location
                this.myService.location_id = 0
                this.myService.location = null
            }
            this.locationUpdating = false
        },
        /**
         * Keep the end time in sync with a changed start time.
         *
         * @param {string | Date | null} e New start time from the picker.
         */
        adjustEndTime(e) {
            if (this.myService.event_class === 'service') {
                this.adjustAllDay()
                return
            }
            const startMoment = moment(e)
            if (!this.myService.end || moment(this.myService.end) < startMoment) {
                this.myService.end = startMoment.add(1, 'hours').toISOString()
                this.endTimeUpdated++
            }
            this.adjustAllDay()
        },
        adjustAllDay() {
            if (!this.myService.is_allday) return
            this.myService.date = moment(this.myService.date).startOf('day').toISOString()
            if (this.myService.end)
                this.myService.end = moment(this.myService.end).endOf('day').toISOString()
            this.endTimeUpdated++
        },
    },
}
</script>

<style scoped></style>
