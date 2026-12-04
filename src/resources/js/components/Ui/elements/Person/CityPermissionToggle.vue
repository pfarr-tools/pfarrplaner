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
    <div
        class="btn-group btn-group-toggle"
        data-bs-toggle="buttons"
    >
        <label
            class="btn btn-light btn-sm no-rights"
            :class="{ active: rights == 'n' }"
        >
            <input
                v-model="rights"
                type="radio"
                value="n"
                title="Keine Rechte"
                @input="changed"
            />
            <span class="mdi mdi-eye-off" /> Keine
        </label>
        <label
            class="btn btn-light btn-sm rights-read"
            :class="{ active: rights == 'r' }"
        >
            <input
                v-model="rights"
                type="radio"
                value="r"
                title="Leserecht"
                @input="changed"
            />
            <span class="mdi mdi-eye" /> Lesen
        </label>
        <label
            class="btn btn-light btn-sm rights-write"
            :class="{ active: rights == 'w' }"
        >
            <input
                v-model="rights"
                type="radio"
                value="w"
                title="Schreibrecht"
                @input="changed"
            />
            <span class="mdi mdi-pencil" /> Schreiben
        </label>
        <label
            class="btn btn-light btn-sm rights-admin"
            :class="{ active: rights == 'a' }"
        >
            <input
                v-model="rights"
                type="radio"
                value="a"
                title="Administrator"
                @input="changed"
            />
            <span class="mdi mdi-account-tie-hat" /> Administrator
        </label>
    </div>
</template>

<script>
export default {
    name: 'CityPermissionToggle',
    props: {
        modelValue: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
    },
    emits: ['update:modelValue', 'input'],
    data() {
        return {
            rights: this.modelValue,
        }
    },
    methods: {
        /**
         * Emit the selected permission level.
         *
         * @param {Event} e Change event of the select element.
         * @returns {void}
         */
        changed(e) {
            const value = /** @type {HTMLSelectElement} */ (e.target).value
            this.$emit('update:modelValue', value)
            this.$emit('input', value)
        },
    },
}
</script>

<style scoped>
.btn-light.no-rights:hover {
    background-color: lightcoral;
}
.btn-light.no-rights.active {
    background-color: #dc3545;
    color: white;
}
.btn-light.rights-read:hover {
    background-color: lightyellow;
}
.btn-light.rights-read.active {
    background-color: #f5d403;
}
.btn-light.rights-write:hover {
    background-color: lightgreen;
}
.btn-light.rights-write.active {
    background-color: #28a745;
}
.btn-light.rights-admin:hover {
    background-color: plum;
}
.btn-light.rights-admin.active {
    background-color: purple;
    color: white;
}
</style>
