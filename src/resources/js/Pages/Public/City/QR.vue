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
            class="alert alert-info"
            v-if="services.length == 0"
        >
            Heute gibt es keine Gottesdienste mit QR-Codes in {{ city.name }}.
        </div>
        <Accordion
            v-else
            id="servicesAccordion"
        >
            <AccordionElement
                v-for="(service, serviceIndex) in myServicesWithQR"
                :title="
                    service.timeText + ': ' + service.titleText + ' (' + service.locationText + ')'
                "
                :key="serviceIndex"
            >
                <img
                    :src="
                        service.konfiapp_event_qr
                            ? route('qrcode', [service.konfiapp_event_qr])
                            : ''
                    "
                    class="img-fluid qr"
                />
                <div class="text-small">{{ getType(service) }}</div>
            </AccordionElement>
        </Accordion>
        <div v-if="servicesWithoutQR">
            <hr />
            <h3>Gottesdienste ohne QR-Code</h3>
            <p>Vielleicht ist für den gesuchten Gottesdienst noch kein QR-Code angelegt?</p>

            <table class="table table-striped">
                <thead></thead>
                <tbody>
                    <tr
                        v-for="(service, serviceKey) in myServicesWithoutQR"
                        :title="
                            service.timeText +
                            ': ' +
                            service.titleText +
                            ' (' +
                            service.locationText +
                            ')'
                        "
                        :key="serviceKey"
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
                                :options="types"
                                v-model="service.konfiapp_event_type"
                                class="text-start"
                            />
                            <button
                                class="btn btn-sm btn-secondary"
                                @click="createQR(service)"
                            >
                                <span class="mdi mdi-qrcode"></span> Anlegen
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

export default {
    name: 'QR',
    components: { FormSelectize, AccordionElement, Accordion },
    props: ['services', 'city', 'types', 'servicesWithoutQR'],
    data() {
        const myServicesWithoutQR = /** @type {QrService[]} */ (this.servicesWithoutQR || [])
        myServicesWithoutQR.forEach((service) => {
            service.konfiapp_event_type = this.city.konfiapp_default_type || null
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
            if (filtered.length === 0) return ''
            return (
                filtered[0]['punktzahl'] +
                (Number(filtered[0]['punktzahl']) === 1 ? ' Punkt' : ' Punkte') +
                ' in der Kategorie ' +
                filtered[0]['name']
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
