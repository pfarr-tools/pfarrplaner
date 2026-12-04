<!--
  - Pfarrplaner
  -
  - @package Pfarrplaner
  - @author Christoph Fischer <chris@toph.de>
  - @copyright (c) Christoph Fischer, https://christoph-fischer.org
  - @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
  - @link https://github.com/pfarr-tools/pfarrplaner
  -->

<script>
import { onMounted, ref, watch } from 'vue'
import { sanitizeHtml } from '@/libraries/sanitizeHtml'

/**
 * Stellt bereinigtes Rich-Text-HTML dar, ohne v-html im Template zu verwenden.
 */
export default {
    name: 'RichText',
    props: {
        /** Rohes HTML aus einem Rich-Text-Feld. */
        html: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        /** HTML-Tag, in dem der bereinigte Inhalt ausgegeben wird. */
        tag: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: 'span',
        },
    },
    setup(props) {
        /** @type {import('vue').Ref<HTMLElement | null>} */
        const container = ref(null)

        /**
         * Schreibt das bereinigte HTML in das Containerelement.
         *
         * @returns {void}
         */
        const render = () => {
            if (container.value) {
                container.value.innerHTML = sanitizeHtml(props.html)
            }
        }

        onMounted(render)
        watch(() => props.html, render, { flush: 'post' })

        return { container }
    },
}
</script>

<template>
    <component
        :is="tag"
        ref="container"
    />
</template>
