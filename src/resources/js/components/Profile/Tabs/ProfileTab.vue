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
                    :model-value="myUser.first_name ?? null"
                    name="first_name"
                    label="Vorname"
                    @update:model-value="myUser.first_name = $event"
                />
                <FormInput
                    :model-value="myUser.last_name ?? null"
                    name="last_name"
                    label="Nachname"
                    @update:model-value="myUser.last_name = $event"
                />
                <FormInput
                    :model-value="myUser.email ?? null"
                    name="email"
                    label="E-Mailadresse"
                    @update:model-value="myUser.email = $event"
                />
                <FormInput
                    :model-value="myUser.office ?? null"
                    name="office"
                    label="Pfarramt/Büro"
                    @update:model-value="myUser.office = $event"
                />
                <FormTextarea
                    :model-value="myUser.address ?? null"
                    name="address"
                    label="Adresse"
                    @update:model-value="myUser.address = $event"
                />
                <FormInput
                    :model-value="myUser.phone ?? null"
                    name="phone"
                    label="Telefon"
                    @update:model-value="myUser.phone = $event"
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
                    :attach-route="route('user.attach', { model: myUser.id })"
                    :detach-route="route('user.detach', { model: myUser.id })"
                />
            </div>
        </div>
    </div>
</template>

<script>
import FormInput from '../../Ui/forms/FormInput.vue'
import FormTextarea from '../../Ui/forms/FormTextarea.vue'
import FormImageAttacher from '../../Ui/forms/FormImageAttacher.vue'

/**
 * Benutzerdatensatz, der im Profil bearbeitet wird.
 *
 * @typedef {Object} ProfileUser
 * @property {number|string} id Kennung des Benutzers.
 * @property {string} [first_name] Vorname.
 * @property {string} [last_name] Nachname.
 * @property {string} [email] E-Mail-Adresse.
 * @property {string} [office] Pfarramt oder Büro.
 * @property {string} [address] Adresse.
 * @property {string} [phone] Telefonnummer.
 * @property {string|null} image Pfad zum Benutzerbild.
 */

export default {
    name: 'ProfileTab',
    components: { FormImageAttacher, FormTextarea, FormInput },
    props: {
        user: {
            /** @type { import('vue').PropType<Record<string, unknown>> } */
            type: Object,
            default: undefined,
        },
    },
    data() {
        return {
            myUser: /** @type {ProfileUser} */ (/** @type {unknown} */ (this.user)),
        }
    },
}
</script>

<style scoped></style>
