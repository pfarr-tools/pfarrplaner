[//]: # (TOC: 3.4 ADR 004 – Gemeinsame Bausteine für fachliche Workflows)

# ADR 004: Gemeinsame Bausteine für fachliche Workflows

- Status: Analyse angenommen, Ausbau schrittweise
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

## Konsequenzen

Fachliche Regeln werden lesbar, testbar und zwischen Web, API und
Hintergrundprozessen wiederverwendbar, ohne die bestehende Datenhaltung oder
Policies zu brechen. Die Einführung erfolgt domänenweise und ist unabhängig von
der Kalenderrevision.
