/** Typdeklaration für die in der Sicherheitsverwaltung genutzte qrcode-API. */
declare module 'qrcode' {
    /**
     * Erzeugt ein PNG-Bild als Daten-URL für den übergebenen Inhalt.
     *
     * @param text Inhalt des QR-Codes.
     * @returns Daten-URL des erzeugten Bildes.
     */
    export function toDataURL(text: string): Promise<string>

    /** Standardexport der qrcode-Bibliothek. */
    const QRCode: { toDataURL: typeof toDataURL }
    export default QRCode
}
