import { readFile, writeFile } from 'node:fs/promises'
import QRCode from 'qrcode'

/**
 * Erzeugt einen QR-Code mit den Einstellungen der KonfiApp.
 *
 * Der Payload wird aus einer Datei gelesen und um abschließende Zeilenumbrüche
 * bereinigt. Als Ausgabe entsteht eine SVG- oder PNG-Datei am angegebenen Pfad.
 *
 * @param {string[]} args Kommandozeilenargumente: Format, Ausgabedatei, Payload-Datei.
 * @returns {Promise<void>} Verspricht den abgeschlossenen Dateischreibvorgang.
 */
async function main(args) {
    const [format, outputFile, payloadFile] = args
    if (!['svg', 'png'].includes(format) || !outputFile || !payloadFile) {
        throw new Error('Usage: generate-qr.mjs <svg|png> <output> <payload-file>')
    }

    const rawPayload = await readFile(payloadFile, 'utf8')
    const payload = rawPayload.replace(/[\r\n]+$/, '')
    const options = {
        errorCorrectionLevel: 'M',
        margin: 1,
        width: 380,
    }

    if (format === 'svg') {
        await writeFile(outputFile, await QRCode.toString(payload, { ...options, type: 'svg' }))
    } else {
        await QRCode.toFile(outputFile, payload, { ...options, type: 'png' })
    }
}

main(process.argv.slice(2)).catch((error) => {
    console.error(error instanceof Error ? error.message : String(error))
    process.exitCode = 1
})
