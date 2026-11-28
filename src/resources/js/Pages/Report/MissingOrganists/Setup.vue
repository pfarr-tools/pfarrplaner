<template>
    <admin-layout title="Suche nach Organist:innen">
        <template v-slot:navbar-left>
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
                name="cities[]"
                label="Organist:innen für folgende Kirchengemeinden erstellen"
                :options="cities"
                v-model="myCities"
                multiple
            />
            <FormDateRangePicker
                label="Gottesdienste von"
                v-model:from="myStart"
                v-model:to="myEnd"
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
    props: ['cities'],
    components: { FormDateRangePicker, FormCsrfToken, FormSelectize, SaveButton },
    data() {
        const pageProps = /** @type {import('../../Inputs/Types/PageTypes').PageProps} */ (
            /** @type {unknown} */ (this.$page.props)
        )

        return {
            myUser: pageProps.currentUser.data.id,
            myStart: moment(),
            myEnd: moment().endOf('year'),
            myCities: this.cities.length > 0 ? [this.cities[0].id] : [],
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
