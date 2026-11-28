/**
 * Typdeklaration für das JavaScript-Paket qrcode, das keine eigenen Typen
 * mitliefert. Die Deklaration beschreibt nur die im Sicherheits-Tab genutzte
 * API und ändert das Laufzeitverhalten des Pakets nicht.
 */

declare module 'qrcode' {
    /** QR-Code-API des Pakets. */
    interface QrCodeApi {
        /**
         * Erzeugt eine Data-URL für den übergebenen Inhalt.
         *
         * @param text Zu codierender Inhalt.
         * @returns Promise mit der PNG-Data-URL.
         */
        toDataURL(text: string): Promise<string>
    }

    const QRCode: QrCodeApi
    export default QRCode
}
