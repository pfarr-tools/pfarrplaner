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
    <div class="container pt-3">
        <div
            v-if="services.length == 0"
            class="alert alert-info"
        >
            Heute gibt es keine Gottesdienste mit QR-Codes in {{ city['name'] }}.
        </div>
        <Accordion
            v-else
            id="servicesAccordion"
        >
            <AccordionElement
                v-for="(service, serviceIndex) in myServicesWithQR"
                :key="serviceIndex"
                :title="
                    service.timeText + ': ' + service.titleText + ' (' + service.locationText + ')'
                "
            >
                <img
                    :src="
                        service.konfiapp_event_qr
                            ? route('qrcode', [service.konfiapp_event_qr])
                            : ''
                    "
                    :alt="'QR-Code für den Gottesdienst ' + service.titleText"
                    class="img-fluid qr"
                />
                <div class="text-small">
                    {{ getType(service) }}
                </div>
            </AccordionElement>
        </Accordion>
        <div v-if="servicesWithoutQR">
            <hr />
            <h3>Gottesdienste ohne QR-Code</h3>
            <p>Vielleicht ist für den gesuchten Gottesdienst noch kein QR-Code angelegt?</p>

            <table class="table table-striped">
                <thead />
                <tbody>
                    <tr
                        v-for="(service, serviceKey) in myServicesWithoutQR"
                        :key="serviceKey"
                        :title="
                            service.timeText +
                            ': ' +
                            service.titleText +
                            ' (' +
                            service.locationText +
                            ')'
                        "
                    >
                        <td>
                            {{
                                service.timeText +
                                ': ' +
                                service.titleText +
                                ' (' +
                                service.locationText +
                                ')'
                            }}
                        </td>
                        <td class="text-end">
                            <FormSelectize
                                v-model="service.konfiapp_event_type"
                                :options="types"
                                class="text-start"
                            />
                            <button
                                class="btn btn-sm btn-secondary"
                                @click="createQR(service)"
                            >
                                <span class="mdi mdi-qrcode" /> Anlegen
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<script>
import Accordion from '../../../components/Ui/accordion/Accordion.vue'
import AccordionElement from '../../../components/Ui/accordion/AccordionElement.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'

/** @typedef {{ id?: string|number, slug?: string, timeText?: string, titleText?: string, locationText?: string, konfiapp_event_qr?: string|null, konfiapp_event_type?: string|number|null }} QrService */
/** @typedef {{ id: string|number, punktzahl?: number, name?: string }} QrType */

/**
 * Gemeinde mit dem voreingestellten KonfiApp-Typ.
 *
 * @typedef {Object} QrCity
 * @property {string|number|null} [konfiapp_default_type] Voreingestellter KonfiApp-Typ.
 */

export default {
    name: 'QR',
    components: { FormSelectize, AccordionElement, Accordion },
    props: {
        services: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        city: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
        types: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
        servicesWithoutQR: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        /** @type {QrCity} */
        const city = /** @type {QrCity} */ (/** @type {unknown} */ (this.city))
        const myServicesWithoutQR = /** @type {QrService[]} */ (this.servicesWithoutQR || [])
        myServicesWithoutQR.forEach((service) => {
            service.konfiapp_event_type = city.konfiapp_default_type || null
        })

        return {
            myServicesWithoutQR,
        }
    },
    computed: {
        /**
         * Filtert die Gottesdienste mit QR-Code für die Akkordeonansicht.
         *
         * @returns {QrService[]} Gottesdienste mit angelegtem QR-Code.
         */
        myServicesWithQR() {
            return /** @type {QrService[]} */ (this.services || []).filter(
                (service) => service.konfiapp_event_qr,
            )
        },
    },
    methods: {
        /**
         * Beschreibt die Kategorie und Punktzahl des gewählten Gottesdiensttyps.
         *
         * @param {QrService} service Gottesdienst mit gewähltem Typ.
         * @returns {string} Beschreibung des Typs.
         */
        getType(service) {
            const types = /** @type {QrType[]} */ (this.types || [])
            const filtered = types.filter((item) => {
                return String(item.id) === String(service.konfiapp_event_type)
            })
            const first = filtered[0]
            if (!first) return ''
            return (
                first['punktzahl'] +
                (Number(first['punktzahl']) === 1 ? ' Punkt' : ' Punkte') +
                ' in der Kategorie ' +
                first['name']
            )
        },
        /**
         * Legt den QR-Code für den gewählten Gottesdienst an.
         *
         * @param {QrService} service Gottesdienst mit gewähltem Typ.
         * @returns {void}
         */
        createQR(service) {
            if (!service.konfiapp_event_type || !service.slug) return
            this.$inertia.post(route('service.createQR', [service.slug]), {
                type: service.konfiapp_event_type,
            })
        },
    },
}
</script>

<style scoped>
.qr {
    width: 100%;
}
</style>
