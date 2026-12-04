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
    <admin-layout title="API Token">
        <p>Hier ist dein aktuelles API Token:</p>
        <div>
            <code>{{ token }}</code>
        </div>
        <NavButton
            type="light"
            icon="mdi mdi-clipboard"
            title="In die Zwischenablage kopieren"
            @click="copyToClipboard"
        >
            In die Zwischenablage kopieren
        </NavButton>
    </admin-layout>
</template>

<script>
import NavButton from '../components/Ui/buttons/NavButton.vue'

export default {
    name: 'ApiToken',
    components: { NavButton },
    props: {
        token: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: null,
        },
    },
    methods: {
        copyToClipboard() {
            const cb = navigator.clipboard
            cb.writeText(this.token ?? '').then(() => {})
        },
    },
}
</script>

<style scoped></style>
