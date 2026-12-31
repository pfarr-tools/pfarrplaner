[//]: # (TOC: 3.6 ADR 006 – Publikation und Delivery entkoppeln)

# ADR 006: Publikation und Delivery entkoppeln

- Status: Analyse angenommen, schrittweise Migration
- Bezug: #323, #344, #345, #346, #327

## Bestand

- `AdConfig` speichert pro Gottesdienst einen Kanal-Slug (`story`, weitere
  `AdChannel`-Slugs), einen Vorlauf-Offset und den Werbetext. `AdChannel`
  gehört zu einer Gemeinde und liefert den Kanal-Schlüssel.
- `AdCentralController::stories` liest laufende `Occurence`-Einträge und
  berechnet die Anzeigezeit aus `adConfigs`.
- Integrationen unter `App\Integrations` (CommuniApp, KonfiApp, YouTube,
  MailNotifications) erben von `AbstractIntegration`, prüfen ihre Konfiguration
  über die Gemeinde und führen HTTP-/Queue-Aufrufe aus. `Outbox` steht seit #327
  für zuverlässige, wiederholbare Seiteneffekte bereit.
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

## Konsequenzen

Fachmodelle werden von Transport- und Retry-Details befreit; Veröffentlichungen
werden nachvollziehbar und rücknehmbar. Die Umstellung erfolgt kanalweise ohne
Big-Bang-Wechsel und behält bestehende Schnittstellen während der Migration.
