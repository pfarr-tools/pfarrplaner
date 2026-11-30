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
    <div class="weddings-tab-config">
        <FormCheck
            v-model="myConfig.mine"
            label="Nur meine eigenen Trauungen anzeigen"
        />
        <FormCheck
            v-model="myConfig.newestFirst"
            label="Späteste Trautermine zuerst anzeigen"
        />
        <FormCheck
            v-model="myConfig.excludeProcessed"
            label="Ins Kirchenbuch eingetragene Trauungen ausblenden"
        />
    </div>
</template>

<script>
import FormCheck from '../../Ui/forms/FormCheck.vue'
export default {
    name: 'WeddingsTabConfig',
    components: { FormCheck },
    props: {
        tab: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: null,
        },
    },
    data() {
        return {
            myConfig:
                /** @type {{ mine?: unknown, newestFirst?: unknown, excludeProcessed?: unknown }} */ (
                    /** @type {unknown} */ (this.tab?.['config'] ?? {})
                ),
        }
    },
}
</script>

<style scoped></style>
