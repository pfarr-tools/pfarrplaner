<template>
    <div class="signature-pad">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label
                class="form-label mb-0"
                :for="canvasId"
                >{{ label }}</label
            >
            <button
                type="button"
                class="btn btn-sm btn-outline-secondary"
                data-testid="clear-signature"
                @click="clear"
            >
                Unterschrift löschen
            </button>
        </div>
        <div class="signature-pad__canvas border rounded bg-white">
            <canvas
                :id="canvasId"
                ref="canvas"
                :aria-label="`Unterschrift von ${label}`"
                @pointerdown="handlePointerDown"
                @pointermove="handlePointerMove"
                @pointerup="handlePointerUp"
            />
        </div>
        <small
            class="text-muted"
            data-testid="signature-state"
            >{{
                isEmpty
                    ? required
                        ? 'Unterschrift erforderlich'
                        : 'Noch nicht unterschrieben'
                    : 'Unterschrift erfasst'
            }}</small
        >
    </div>
</template>

<script>
let nextId = 0

/**
 * @typedef {{ x: number, y: number }} SignaturePoint
 */

/**
 * Capture one person's electronic signature as a PNG image.
 */
export default {
    name: 'SignaturePadField',
    props: {
        label: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            required: true,
        },
        modelValue: {
            /** @type { import('vue').PropType<string | null> } */
            type: String,
            default: '',
        },
        required: {
            /** @type { import('vue').PropType<boolean> } */
            type: Boolean,
            default: false,
        },
    },
    emits: ['update:modelValue', 'changed'],
    data() {
        return {
            canvasId: `signature-pad-${nextId++}`,
            context: /** @type {CanvasRenderingContext2D | null} */ (null),
            drawing: false,
            isEmpty: !this.modelValue,
            lastPoint: /** @type {SignaturePoint | null} */ (null),
            strokes: /** @type {SignaturePoint[][]} */ ([]),
        }
    },
    mounted() {
        const canvas = this.getCanvas()
        if (!canvas) return
        this.context = canvas.getContext('2d')
        this.resizeCanvas()
        window.addEventListener('resize', this.resizeCanvas)
    },
    beforeUnmount() {
        window.removeEventListener('resize', this.resizeCanvas)
    },
    methods: {
        /**
         * Return the canvas element once the template ref has been mounted.
         *
         * @returns {HTMLCanvasElement | null} The canvas element.
         */
        getCanvas() {
            return /** @type {HTMLCanvasElement | null} */ (this.$refs['canvas'])
        },
        /**
         * Keep the canvas density-independent while preserving drawn points.
         *
         * @returns {void}
         */
        resizeCanvas() {
            const canvas = this.getCanvas()
            if (!this.context || !canvas) return
            const ratio = Math.max(window.devicePixelRatio || 1, 1)
            canvas.width = Math.max(canvas.offsetWidth, 300) * ratio
            canvas.height = Math.max(canvas.offsetHeight, 144) * ratio
            if (typeof this.context.setTransform === 'function') {
                this.context.setTransform(ratio, 0, 0, ratio, 0, 0)
            }
            this.redraw()
        },
        /**
         * Prevent browser scrolling while starting a signature stroke.
         *
         * @param {PointerEvent} event Pointer event from the canvas.
         * @returns {void}
         */
        handlePointerDown(event) {
            const target = /** @type {Element | null} */ (event.currentTarget)
            target?.setPointerCapture?.(event.pointerId)
            this.drawing = true
            const point = this.pointFromEvent(event)
            this.lastPoint = point
            this.strokes.push([point])
        },
        /**
         * Draw one pointer segment and retain it for orientation changes.
         *
         * @param {PointerEvent} event Pointer event from the canvas.
         * @returns {void}
         */
        handlePointerMove(event) {
            const context = this.context
            const lastPoint = this.lastPoint
            if (!this.drawing || !context || !lastPoint) return
            const point = this.pointFromEvent(event)
            context.beginPath()
            context.moveTo(lastPoint.x, lastPoint.y)
            context.lineTo(point.x, point.y)
            context.stroke()
            const stroke = this.strokes.at(-1)
            if (stroke) stroke.push(point)
            this.lastPoint = point
        },
        /**
         * Finish the current pointer stroke and publish its PNG image.
         *
         * @returns {void}
         */
        handlePointerUp() {
            this.drawing = false
            this.lastPoint = null
            this.emitSignature()
        },
        /**
         * Convert viewport coordinates into canvas coordinates.
         *
         * @param {PointerEvent} event Pointer event.
         * @returns {{x: number, y: number}} Canvas coordinates.
         */
        pointFromEvent(event) {
            const canvas = this.getCanvas()
            if (!canvas) return { x: event.clientX, y: event.clientY }
            const bounds = canvas.getBoundingClientRect()
            return { x: event.clientX - bounds.left, y: event.clientY - bounds.top }
        },
        /**
         * Redraw all retained strokes after a canvas resize.
         *
         * @returns {void}
         */
        redraw() {
            const canvas = this.getCanvas()
            const context = this.context
            if (!canvas || !context) return
            context.clearRect(0, 0, canvas.width, canvas.height)
            context.lineWidth = 1.6
            context.lineCap = 'round'
            context.strokeStyle = '#111'
            this.strokes.forEach((stroke) => {
                if (stroke.length < 2) return
                const first = stroke[0]
                if (!first) return
                context.beginPath()
                context.moveTo(first.x, first.y)
                stroke.slice(1).forEach((point) => context.lineTo(point.x, point.y))
                context.stroke()
            })
        },
        /**
         * Emit the current signature image after a completed stroke.
         *
         * @returns {void}
         */
        emitSignature() {
            this.isEmpty = this.strokes.length === 0
            const canvas = this.getCanvas()
            const image = this.isEmpty || !canvas ? '' : canvas.toDataURL('image/png')
            this.$emit('update:modelValue', image)
            this.$emit('changed', image)
        },
        /**
         * Clear the current signature.
         *
         * @returns {void}
         */
        clear() {
            this.strokes = []
            const canvas = this.getCanvas()
            if (canvas && this.context) {
                this.context.clearRect(0, 0, canvas.width, canvas.height)
            }
            this.isEmpty = true
            this.$emit('update:modelValue', '')
            this.$emit('changed', '')
        },
    },
}
</script>

<style scoped>
.signature-pad__canvas {
    height: 9rem;
    touch-action: none;
}

.signature-pad__canvas canvas {
    display: block;
    height: 100%;
    width: 100%;
}
</style>
