<template>
    <admin-layout title="Suche nach Organist:innen">
        <template #navbar-left>
            <SaveButton
                label="Erstellen"
                title="Suche nach Organist:innen"
                @click="renderReport"
            />
        </template>
        <form
            method="post"
            :action="route('reports.render', { report: 'missingOrganists' })"
            @submit.prevent="renderReport"
        >
            <FormCsrfToken />
            <FormSelectize
                v-model="myCities"
                name="cities[]"
                label="Organist:innen für folgende Kirchengemeinden erstellen"
                :options="cities"
                multiple
            />
            <FormDateRangePicker
                v-model:from="myStart"
                v-model:to="myEnd"
                label="Gottesdienste von"
                iso-date
            />
        </form>
    </admin-layout>
</template>

<script>
import SaveButton from '../../../components/Ui/buttons/SaveButton.vue'
import FormSelectize from '../../../components/Ui/forms/FormSelectize.vue'
import FormCsrfToken from '../../../components/Ui/forms/FormCsrfToken.vue'
import FormDateRangePicker from '../../../components/Ui/forms/FormDateRangePicker.vue'
import { submitReportForm } from '../../../helpers/submitReportForm'
export default {
    name: 'Setup',
    components: { FormDateRangePicker, FormCsrfToken, FormSelectize, SaveButton },
    props: {
        cities: {
            /** @type { import('vue').PropType<unknown[]> } */
            type: Array,
            /**
             * Liefert als Standardwert eine leere Liste.
             */
            default: () => [],
        },
    },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )
        /** @type {Array<{ id: number | string }>} */
        const cities = /** @type {Array<{ id: number | string }>} */ (this.cities)

        return {
            myUser: pageProps.currentUser.data.id,
            myStart: moment(),
            myEnd: moment().endOf('year'),
            myCities: cities.length > 0 ? [cities[0]?.id ?? null] : [],
        }
    },
    methods: {
        renderReport() {
            submitReportForm(route('reports.render', { report: 'missingOrganists' }), {
                cities: this.myCities,
                start: this.myStart,
                end: this.myEnd,
            })
        },
    },
}
</script>

<style scoped></style>
