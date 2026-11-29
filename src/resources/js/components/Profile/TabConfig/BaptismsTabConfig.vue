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
    <div class="baptisms-tab-config">
        <FormCheck
            v-model="myConfig.mine"
            label="Nur meine eigenen Taufen anzeigen"
        />
        <FormCheck
            v-model="myConfig.showRequests"
            label="Taufanfragen anzeigen"
        />
        <FormCheck
            v-model="myConfig.newestFirst"
            label="Späteste Tauftermine zuerst anzeigen"
        />
        <FormCheck
            v-model="myConfig.excludeProcessed"
            label="Ins Kirchenbuch eingetragene Taufen ausblenden"
        />
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'
export default {
    name: 'BaptismsTabConfig',
    components: { FormCheck },
    props: {
        tab: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: null,
        },
    },
    /**
     * Stellt die Konfiguration des übergebenen Reiters als bearbeitbaren Zustand bereit.
     *
     * @returns {{ myConfig: Record<string, unknown> }} Bearbeitbare Reiterkonfiguration.
     */
    data() {
        const myConfig = /** @type {Record<string, unknown>} */ (
            /** @type {unknown} */ (this.tab.config || {})
        )
        return { myConfig }
    },
}
</script>

<style scoped></style>
