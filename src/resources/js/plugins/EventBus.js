/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 * @version git: $Id$
 *
 *
 * Pfarrplaner is based on the Laravel framework (https://laravel.com).
 * This file may contain code created by Laravel's scaffolding functions.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <http://www.gnu.org/licenses/>.
 */

/**
 * See https://yavuztas.dev/javascript/vuejs/2019/11/10/type-based-global-events-in-vuejs.html
 */
import mitt from 'mitt'

const eventBusGlobalKey = '__pfarrplanerEventBus'

/**
 * Event payloads published through the shared application bus.
 * @typedef {Record<string, object>} AppEvents
 */

/**
 * Event class exposing a stable name for bus subscriptions.
 * @typedef {Function & { eventName?: string }} EventClass
 */

/**
 * Vue application carrying the emitter as a global property.
 * @typedef {{ config: { globalProperties: { $bus?: unknown } } }} BusApp
 */

/**
 * Keep one emitter for all Vite chunks loaded by the application.
 *
 * @returns {import('mitt').Emitter<AppEvents>} Shared event emitter.
 */
function getEmitter() {
    const globals = /** @type {{ __pfarrplanerEventBus?: import('mitt').Emitter<AppEvents> }} */ (
        /** @type {unknown} */ (globalThis)
    )
    const existing = globals[eventBusGlobalKey]
    if (existing) return existing

    const created = /** @type {import('mitt').Emitter<AppEvents>} */ (mitt())
    globals[eventBusGlobalKey] = created
    return created
}

const emitter = getEmitter()

/**
 * Resolve a stable event key that survives bundling and minification.
 *
 * @param {EventClass} eventClass Event class.
 * @returns {string} Event key.
 */
function getEventKey(eventClass) {
    return eventClass.eventName || eventClass.name
}

export default {
    /**
     * Register the shared emitter as a Vue global property.
     *
     * @param {BusApp} app Vue application instance.
     * @returns {void}
     */
    install(app) {
        app.config.globalProperties.$bus = emitter
    },

    /**
     * Listen to an event until the listener is removed explicitly.
     *
     * @param {EventClass} eventClass Event class.
     * @param {Function} handler Event listener.
     * @returns {void}
     */
    listen(eventClass, handler) {
        emitter.on(
            getEventKey(eventClass),
            /** @type {(event: object) => void} */ (/** @type {unknown} */ (handler)),
        )
    },

    /**
     * Listen to an event exactly once.
     *
     * @param {EventClass} eventClass Event class.
     * @param {Function} handler Event listener.
     * @returns {void}
     */
    listenOnce(eventClass, handler) {
        /**
         * Remove the wrapper after the first matching event was delivered.
         *
         * @param {object} e Published event.
         * @returns {void}
         */
        const wrapper = (e) => {
            handler(e)
            emitter.off(getEventKey(eventClass), wrapper)
        }
        emitter.on(getEventKey(eventClass), wrapper)
    },

    /**
     * Remove one listener or all listeners of an event.
     *
     * @param {EventClass} eventClass Event class.
     * @param {Function} [handler] Listener to remove.
     * @returns {void}
     */
    remove(eventClass, handler) {
        if (handler) {
            emitter.off(
                getEventKey(eventClass),
                /** @type {(event: object) => void} */ (/** @type {unknown} */ (handler)),
            )
        } else {
            emitter.off(getEventKey(eventClass))
        }
    },

    /**
     * Drop every registered listener.
     *
     * @returns {void}
     */
    removeAll() {
        emitter.all.clear()
    },

    /**
     * Publish an event instance to its registered listeners.
     *
     * @param {object} event Event instance to publish.
     * @returns {void}
     */
    publish(event) {
        emitter.emit(getEventKey(event.constructor), event)
    },
}
