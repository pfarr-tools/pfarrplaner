/*
 * Pfarrplaner
 *
 * @package Pfarrplaner
 * @author Christoph Fischer <chris@toph.de>
 * @copyright (c) Christoph Fischer, https://christoph-fischer.org
 * @license https://www.gnu.org/licenses/gpl-3.0.txt GPL 3.0 or later
 * @link https://github.com/pfarr-tools/pfarrplaner
 */

/**
 * Stellt sicher, dass die Browsersuite nur eine freigegebene Testinstanz trifft.
 *
 * Die Prüfung läuft zur Laufzeit der Suite und nicht beim Einlesen der
 * Konfiguration, damit statische Werkzeuge die Playwright-Konfiguration
 * laden können, ohne eine Testumgebung freigeben zu müssen.
 *
 * @returns {void} Nichts; bei einer unzulässigen Zielumgebung wird abgebrochen.
 */
export default function globalSetup() {
    if (process.env.PLAYWRIGHT_E2E !== '1') {
        throw new Error(
            'PLAYWRIGHT_E2E=1 muss gesetzt sein, damit die Suite nur gegen eine ' +
                'ausdrücklich freigegebene Testumgebung läuft.',
        )
    }

    const baseURL = (process.env.PLAYWRIGHT_BASE_URL ?? process.env.APP_URL ?? '')
        .trim()
        .replace(/\/+$/, '')
    if (baseURL === '') {
        throw new Error('PLAYWRIGHT_BASE_URL (oder APP_URL) muss gesetzt sein.')
    }

    let hostname
    try {
        hostname = new URL(baseURL).hostname.toLowerCase()
    } catch {
        throw new Error('PLAYWRIGHT_BASE_URL ist keine gültige URL.')
    }
    if (
        hostname === 'pfarrplaner.de' ||
        hostname.endsWith('.pfarrplaner.de') ||
        hostname.includes('produktiv') ||
        hostname.includes('production')
    ) {
        throw new Error(
            'E2E-Tests dürfen niemals gegen eine Produktivinstanz laufen. ' +
                'Nutze eine isolierte Testumgebung und PLAYWRIGHT_E2E=1.',
        )
    }
}
