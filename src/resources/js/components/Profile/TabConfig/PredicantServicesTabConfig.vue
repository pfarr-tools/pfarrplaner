<template>
    <p class="text-muted mb-0">Die Gemeindeauswahl wird direkt im Reiter gespeichert.</p>
</template>

<script>
export default {
    name: 'PredicantServicesTabConfig',
    props: {
        tab: {
            /** @type { import('vue').PropType<any> } */
            type: String,
            default: null,
        },
    },
}
</script>
