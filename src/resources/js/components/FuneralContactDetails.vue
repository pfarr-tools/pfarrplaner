<template>
    <div class="funeral-contact-details">
        <strong v-if="person.name">{{ person.name }}</strong>
        <div v-if="person.phone">
            <a :href="`tel:${person.phone}`">{{ person.phone }}</a>
        </div>
        <div v-if="person.email">
            <a :href="`mailto:${person.email}`">{{ person.email }}</a>
        </div>
        <div
            v-if="!person.phone && !person.email"
            class="text-muted"
        >
            Keine Kontaktdaten hinterlegt.
        </div>
        <button
            v-if="person.phone || person.email"
            type="button"
            class="btn btn-light btn-sm mt-1"
            :aria-label="`Kontaktdaten von ${person.name ?? 'Person'} kopieren`"
            @click="copyDetails"
        >
            <span
                class="mdi mdi-content-copy"
                aria-hidden="true"
            />
            Kontaktdaten kopieren
        </button>
        <span
            v-if="copied"
            class="visually-hidden"
            role="status"
            >Kontaktdaten kopiert.</span
        >
    </div>
</template>

<script>
/**
 * Zeigt vorhandene Kontaktdaten als Telefon- und E-Mail-Link mit Kopieraktion.
 *
 * @typedef {{name?: string|null, phone?: string|null, email?: string|null}} ContactPerson
 */
export default {
    name: 'FuneralContactDetails',
    props: {
        person: {
            /** @type {import('vue').PropType<ContactPerson>} */
            type: Object,
            required: true,
        },
    },
    data() {
        return { copied: false }
    },
    methods: {
        /**
         * Kopiert Name und vorhandene Kontaktdaten.
         *
         * @returns {Promise<void>} Abschluss des Kopiervorgangs.
         */
        async copyDetails() {
            const details = [this.person.name, this.person.phone, this.person.email]
                .filter(Boolean)
                .join('\n')
            await navigator.clipboard.writeText(details)
            this.copied = true
        },
    },
}
</script>
