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
    <div class="profile-tab">
        <div class="row">
            <div class="col-md-8">
                <FormInput
                    v-model="myUser.first_name"
                    name="first_name"
                    label="Vorname"
                />
                <FormInput
                    v-model="myUser.last_name"
                    name="last_name"
                    label="Nachname"
                />
                <FormInput
                    v-model="myUser.email"
                    name="email"
                    label="E-Mailadresse"
                />
                <FormInput
                    v-model="myUser.office"
                    name="office"
                    label="Pfarramt/Büro"
                />
                <FormTextarea
                    v-model="myUser.address"
                    name="address"
                    label="Adresse"
                />
                <FormInput
                    v-model="myUser.phone"
                    name="phone"
                    label="Telefon"
                />
            </div>
            <div class="col-md-4">
                <FormImageAttacher
                    v-model="myUser.image"
                    name="image"
                    :no-pixabay="true"
                    label="Benutzerbild"
                    :allow-uncropped="false"
                    :cropper-stencil="{ aspectRatio: 1 }"
                    :attach-route="route('user.attach', { model: user.id })"
                    :detach-route="route('user.detach', { model: user.id })"
                />
            </div>
        </div>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormImageAttacher from '../../Ui/forms/FormImageAttacher.vue'

export default {
    name: 'ProfileTab',
    components: { FormImageAttacher, FormTextarea, FormInput },
    props: {
        user: {
            /** @type { import('vue').PropType<any> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        return {
            myUser: this.user,
        }
    },
}
</script>

<style scoped></style>
