import dayjs from 'dayjs'

/**
 * Submit report settings by building a temporary hidden form.
 *
 * @param {string} action Report rendering endpoint.
 * @param {Record<string, unknown>} [data] Form values, may contain nested objects and arrays.
 * @returns {void}
 */
export function submitReportForm(action, data = {}) {
    const form = document.createElement('form')
    form.method = 'post'
    form.action = action
    form.style.display = 'none'

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
    if (csrfToken) {
        appendInput(form, '_token', csrfToken)
    }

    Object.entries(data).forEach(([key, value]) => {
        appendValue(form, key, value)
    })

    document.body.appendChild(form)
    form.submit()
    form.remove()
}

/**
 * Append a value to the form, expanding arrays and nested objects.
 *
 * @param {HTMLFormElement} form Target form.
 * @param {string} key Hidden input name.
 * @param {unknown} value Value to serialize.
 * @returns {void}
 */
function appendValue(form, key, value) {
    if (value === undefined || value === null) return

    if (Array.isArray(value)) {
        ;/** @type {unknown[]} */ (value).forEach((item) => appendValue(form, `${key}[]`, item))
        return
    }

    if (isDayjsValue(value) || value instanceof Date) {
        appendInput(form, key, normalizeValue(value))
        return
    }

    if (typeof value === 'object') {
        Object.entries(/** @type {Record<string, unknown>} */ (value)).forEach(
            ([nestedKey, nestedValue]) => {
                appendValue(form, `${key}[${nestedKey}]`, nestedValue)
            },
        )
        return
    }

    appendInput(form, key, normalizeValue(value))
}

/**
 * Add a single hidden input to the report form.
 *
 * @param {HTMLFormElement} form Target form.
 * @param {string} name Hidden input name.
 * @param {string} value Hidden input value.
 * @returns {void}
 */
function appendInput(form, name, value) {
    const input = document.createElement('input')
    input.type = 'hidden'
    input.name = name
    input.value = value
    form.appendChild(input)
}

/**
 * Convert a scalar or date-like value into a hidden input string.
 *
 * @param {unknown} value Value to normalize.
 * @returns {string} String representation accepted by the form.
 */
function normalizeValue(value) {
    if (typeof value === 'boolean') return value ? '1' : '0'
    if (typeof value === 'number') return `${value}`
    if (isDayjsValue(value)) return value.toISOString()
    if (value instanceof Date) return value.toISOString()
    return /** @type {string} */ (value)
}

/**
 * Detect a dayjs value, which replaces moment in the current frontend.
 *
 * @param {unknown} value Value to inspect.
 * @returns {value is import('dayjs').Dayjs} Whether the value is a dayjs instance.
 */
function isDayjsValue(value) {
    return dayjs.isDayjs(value)
}
