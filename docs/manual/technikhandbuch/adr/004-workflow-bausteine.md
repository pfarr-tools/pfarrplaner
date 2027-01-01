[//]: # (TOC: 3.4 ADR 004 – Gemeinsame Bausteine für fachliche Workflows)

# ADR 004: Gemeinsame Bausteine für fachliche Workflows

- Status: Angenommen, für Abwesenheiten und Opferabrechnung umgesetzt
- Bezug: #323, #347, #350, #336, #337

## Bestand

Fachliche Zustände sind heute heterogen modelliert:

- `Absence::workflow_status` nutzt Integer-Konstanten (`STATUS_NEW`,
  `STATUS_CHECKED`, `STATUS_APPROVED`, `STATUS_SELF_ADMINISTERED`,
  `STATUS_SELF_ADMINISTERED_AND_APPROVED`) und prüft Übergänge über
  Controller/Requests/Listener.
- `OfferingSettlement` nutzt `status` (`draft`/`finalized`), Revisionen und
  eine Sperre geschützter Felder in `Service` (`assertOfferingsEditable`).
- `CalendarEntry` trennt fachlichen `status` (`confirmed`/`tentative`/
  `cancelled`) von Sichtbarkeit und Belegt-Status.
- Entitäten wie `Service`, `Booking` und Papierkorb nutzen Soft Deletes,
  Timestamps und Policies als implizite Lebenszyklusregeln.

## Entscheidung

Es wird keine universelle BPMN- oder Workflow-Engine eingeführt. Stattdessen
entstehen kleine, typisierte Bausteine:

1. **State-Enums** mit stabilen Werten und Übergangsmatrix pro Fachdomäne
   (z. B. `AbsenceState`, `OfferingSettlementState`), kompatibel zu den
   bestehenden Datenbankspalten.
2. **Transition-Service** je Domäne mit `authorize(actor, subject, transition)`,
   Prüfung der erlaubten Übergänge, Idempotenz und Ausführung in einer
   Transaktion; Events werden nach Commit ausgelöst.
3. **Fachliche Historie** für jede Transition (Akteur, Zeitpunkt, Grund,
   Vorher/Nachher) gemäß ADR 003.
4. **Fristen und Abschluss-Sperren** als explizite Policy/Guard-Prüfungen
   (z. B. finale Opferabrechnung blockiert Änderungen geschützter Felder),
   keine versteckten Schreibpfade.
5. **Autorisierung** bleibt bei Policies/Spatie (ADR 001 und #337); der
   Workflow-Service prüft zusätzlich den Kontext (Capability, Objekt, Zeit).

## Migrationsplan

1. Pilot `Absence`: bestehende Integer-Statuswerte über ein Enum mit
   Kompatibilitätsmapping kapseln; bestehende Requests/Listener auf den
   Transition-Service umstellen; Regressionstests für alle bestehenden
   Statusübergänge und Benachrichtigungen erhalten.
2. Pilot `OfferingSettlement`: `draft`/`finalized`/Revision als Enum und
   Guard-Service abbilden; die bestehende Sperre in `Service` delegiert an den
   Guard und bleibt für alte Daten kompatibel.
3. Weitere Domänen nur bei konkretem Bedarf anbinden (keine pauschale
   Migration aller Modelle).
4. Tests decken erlaubte/abgelehnte Übergänge, Rollen/Gemeindegrenzen,
   Wiederholung/Idempotenz, Fristen, Rollback und Event-Zeitpunkt ab.

## Umsetzungsstand

- `AbsenceState` (Integer-Kompatibilitätsmapping) und
  `OfferingSettlementState` (`pending`/`finalized`) bilden die typisierten
  Zustände mit Übergangsmatrizen.
- `AbsenceTransitionService` prüft die Übergangsmatrix, autorisiert über
  `AbsencePolicy::transition` (Urlaubsadministration, Genehmigung,
  Self-Administration), führt den Wechsel transaktional und idempotent aus,
  setzt Prüf-/Freigabedaten, schreibt genau einen Historieneintrag und löst
  `AbsenceUpdated` erst nach dem Commit aus. API-Controller und der
  Web-Absence-Controller nutzen diesen Pfad; Benachrichtigungen laufen über
  den bestehenden Listener.
- `OfferingSettlementTransitionService` autorisiert Statuswechsel über
  `OfferingSettlementPolicy`, prüft die Übergangsmatrix und historisiert den
  Übergang. `OfferingSettlementFinalizer` nutzt ihn für
  `pending -> finalized`.
  `OfferingSettlementGuard` kapselt die Sperre geschützter Opferfelder
  (`Service::assertOfferingsEditable` delegiert dorthin) und die konfigurierbare
  Korrekturfrist (`OFFERING_SETTLEMENT_CORRECTION_DEADLINE_DAYS`, Standard 365
  Tage). `OfferingSettlementRevisionService` prüft Autorisierung und Frist und
  historisiert die Korrektur; die Verknüpfung zu unveränderlichen
  Opferurkunden-Artefakten beschreibt ADR 007.
- Tests decken erlaubte/abgelehnte Übergänge, unautorisierte Akteure,
  Idempotenz, Historie, Abschluss-Sperre und Fristablauf ab.

## Konsequenzen

Fachliche Regeln werden lesbar, testbar und zwischen Web, API und
Hintergrundprozessen wiederverwendbar, ohne die bestehende Datenhaltung oder
Policies zu brechen. Die Einführung erfolgt domänenweise und ist unabhängig von
der Kalenderrevision.
