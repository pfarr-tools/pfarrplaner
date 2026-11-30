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
    <admin-layout :title="title + ' einrichten'">
        <template #navbar-left>
            <button
                class="btn btn-primary"
                @click="submit"
            >
                <span class="d-inline d-md-none mdi mdi-download" />
                <span class="d-none d-md-inline">Herunterladen</span>
            </button>
            <button
                class="btn btn-light ms-1"
                @click="back"
            >
                <span class="d-inline d-md-none mdi mdi-chevron-left" />
                <span class="d-none d-md-inline">Zurück</span>
            </button>
        </template>
        <div class="alert alert-info">
            Zu diesem Ausgabeformat gibt es Einstellungen, die du verändern kannst:
        </div>
        <Card>
            <CardHeader>Einstellungen für {{ title }}</CardHeader>
            <CardBody>
                <form
                    id="configForm"
                    method="post"
                    :action="
                        route('liturgy.download', {
                            service: service.slug,
                            key: sheetConfig.key,
                        })
                    "
                >
                    <FormCsrfToken />
                    <slot />
                </form>
            </CardBody>
        </Card>
    </admin-layout>
</template>

<script>
import Card from '../../../components/Ui/cards/card.vue'
import CardHeader from '../../../components/Ui/cards/cardHeader.vue'
import CardBody from '../../../components/Ui/cards/cardBody.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'

/**
 * @typedef {{ slug: string, [key: string]: unknown }} LiturgyConfigService
 */

export default {
    name: 'LiturgySheetConfigurationLayout',
    components: { FormCsrfToken, CardBody, CardHeader, Card },
    props: {
        title: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            required: true,
        },
        service: {
            /** @type {import('vue').PropType<LiturgyConfigService>} */
            type: Object,
            required: true,
        },
        sheetConfig: {
            /** @type {import('vue').PropType<import('../../../components/LiturgyEditor/Types/LiturgyEditorTypes').LiturgySheet>} */
            type: Object,
            required: true,
        },
    },
    methods: {
        /**
         * Sendet das Einstellungsformular des Liturgieblatts ab.
         *
         * @returns {void}
         */
        submit() {
            const form = /** @type {HTMLFormElement | null} */ (
                document.getElementById('configForm')
            )
            form?.submit()
        },
        back() {
            history.back()
        },
    },
}
</script>

<style scoped></style>
