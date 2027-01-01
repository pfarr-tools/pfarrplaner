[//]: # (TOC: 3.6 ADR 006 – Publikation und Delivery entkoppeln)

# ADR 006: Publikation und Delivery entkoppeln

- Status: Analyse angenommen, schrittweise Migration
- Bezug: #323, #344, #345, #346, #327

## Bestand und Inventar

- `AdConfig` speichert pro Gottesdienst einen Kanal-Slug (`story`, weitere
  `AdChannel`-Slugs), einen Vorlauf-Offset und den Werbetext. `AdChannel`
  gehört zu einer Gemeinde und liefert den Kanal-Schlüssel. Die eingebauten
  Kanäle stehen in `config/ads.php`:
  - `story`: zentrale Story-Anzeige (`AdCentralController`/Story-Display),
    inzwischen über die Publikationsschicht und `StoryPublicationAdapter`.
  - `communiapp`: eigene Veranstaltung in CommuniApp, synchron über
    `communiapp:push`/`CommuniAppIntegration` und asynchron über
    `CommuniAppPublicationAdapter`.
  - `bekanntgaben`, `newsletter`, `ppt`: interne Darstellungen in
    Ankündigungen, Newsletter- und PowerPoint-Berichten; sie bleiben
    synchrone Legacy-Konsumenten ohne externen Delivery-Adapter.
- `AdCentralController::stories` delegiert an `StoryDisplayService` und liest
  aktive Vorkommen über `RecurrenceService`; aktive Publikations-Snapshots
  liefern Text, Titel und Vorlauf.
- Integrationen unter `App\Integrations`:
  - CommuniApp: nutzt Gemeinde-Token und Standardgruppe, veröffentlicht und
    löscht Veranstaltungen über HTTPS; der Delivery-Adapter arbeitet über die
    Outbox und nimmt bei Rücknahme die externe Kennung zurück.
  - KonfiApp: verwaltet Event-Typen und QR-Codes anhand eines API-Schlüssels
    der Gemeinde; keine `AdConfig`-Auslieferung, bestehende Listener bleiben
    kompatibel.
  - YouTube: verwaltet Livestreams/Broadcasts über Google-Zugangsdaten; keine
    `AdConfig`-Auslieferung, bestehende Streaming-Pfade bleiben unverändert.
  - MailNotifications: Listener für Gottesdienständerungen über
    `Subscription`; die Klasse erbt nicht von `AbstractIntegration`, sondern
    nutzt die Abonnentenverwaltung direkt.
- `AbstractIntegration` stellt gemeinsame Aktivierungs- und Planungshaken
  bereit. `Outbox` steht seit #327 für zuverlässige, wiederholbare
  Seiteneffekte mit Backoff bereit.
- `OfferingSettlementFinalizer` zeigt bereits eine sichere Musterlösung:
  Snapshot, Manifest, Prüfsummen und atomare Speicherung.

## Entscheidung

Publikation wird in vier getrennte Verantwortlichkeiten zerlegt:

1. **Inhalt/Quelle:** Fachmodell (z. B. `Service`) und ein typisierter
   `PublicationPayload` (Titel, Text, Zeitraum, Zielgruppe, Darstellung).
   Keine Transport- oder Zustelldetails in Fachmodellen.
2. **Freigabe/Datenschutz:** explizite Policy/Guard-Prüfung, welche Inhalte
   für welchen Kanal und welche Zielgruppe freigegeben sind; sensible Felder
   werden vor der Freigabe entfernt. Kalender-/Kanal-Sichtbarkeit ist keine
   Sicherheitsgrenze.
3. **Delivery-Adapter:** je Kanal ein Adapter (z. B. CommuniApp, KonfiApp,
   YouTube, Mail, ICS), der nur Payload + Zielkonfiguration erhält und
   idempotent über die Outbox/Queue arbeitet (Retry, Backoff, Deduplizierung).
4. **Status/Rücknahme:** persistierter Zustand je Veröffentlichung
   (`pending`, `delivered`, `failed`, `withdrawn`) mit externer Kennung,
   Fehlerursache, Zeitstempeln und Rücknahmeoperation; keine Zustandsverwaltung
   in `AdConfig` selbst.

`AdConfig`/`AdChannel` bleiben in einer Übergangsphase als kompatible
Konfigurationsquellen erhalten. Neue Veröffentlichungen schreiben in ein
getrenntes `publications`-Modell (Quelle, Kanal, Status, Payload-Snapshot,
Outbox-Referenz) und nutzen die bestehenden Adapter über eine Fassade.

## Umsetzungsreihenfolge

1. Bestandsaufnahme der tatsächlich aktiven Kanäle und Integrationen mit
   Verbraucher- und Datenschutzprüfung (CommuniApp/YouTube/KonfiApp/Mail).
2. `Publication`-DTO und Statusmodell entwerfen; `AdConfig`-Werte beim
   Auslösen in unveränderliche Payload-Snapshots überführen.
3. Pilot Story-Werbung: Anzeige über den zentralen Query-/Payload-Pfad,
   Rücknahme und Status sichtbar machen; `Occurence`-Direktabfrage ablösen.
4. Weitere Adapter schrittweise über Outbox anbinden; bestehende synchrone
   Aufrufe bleiben kompatibel und werden erst nach Vergleichstests entfernt.
5. Tests: Freigabe-/Datenschutzfilter, Wiederholung/Deduplizierung, Rücknahme,
   Queue-Ausfall, Statusübergänge und kompatible Altkonfiguration.

## Umsetzungsstand

- `PublicationReleaseGuard` prüft die Freigabe über die bestehende
  `AdConfigPolicy`, validiert Quelle/Kanal und entfernt sensible Schlüssel aus
  Ziel- und Metadaten vor dem Snapshot. `LegacyAdConfigBridge` bildet Titel
  ohne Kasualien-Namen und übernimmt keine internen Bemerkungen.
- `PublicationService` führt Status (`pending`, `delivered`, `failed`,
  `withdrawn`), Deduplizierung, Outbox-Zustellung, Rücknahme und erneute
  Zustellung zusammen. Fehler markieren `failed` samt Fehlerursache; die
  Outbox wiederholt mit Backoff; fehlgeschlagene Publikationen können über
  `retry` erneut geplant werden.
- `AdConfig`-Aktionen lösen Publikationen aus, aktualisieren Snapshots,
  nehmen überholte oder gelöschte Publikationen zurück. Der
  `LegacyAdConfigBridge` aktualisiert bestehende Publikationen bei
  Gottesdienständerungen und nimmt sie beim Löschen zurück;
  `ServicePublicationService` delegiert die Synchronisation an ihn.
- Die Synchronität der Legacy-Kanäle bleibt erhalten; nur konfigurierte
  Delivery-Adapter (`story`, `communiapp`) werden über die Outbox zugestellt.

## Konsequenzen

Fachmodelle werden von Transport- und Retry-Details befreit; Veröffentlichungen
werden nachvollziehbar und rücknehmbar. Die Umstellung erfolgt kanalweise ohne
Big-Bang-Wechsel und behält bestehende Schnittstellen während der Migration.
