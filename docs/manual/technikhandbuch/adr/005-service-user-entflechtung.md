[//]: # (TOC: 3.5 ADR 005 – Service- und User-Modell weiter entflechten)

# ADR 005: Service- und User-Modell nach der Kalenderrevision entflechten

- Status: Analyse angenommen, schrittweise Migration
- Bezug: #323, #329, #332, #333, #313, #337

## Bestand

`Service` ist heute das zentrale Fachmodell für Gottesdienste und Veranstaltungen
und bündelt zugleich:

- Stammdaten, Zeit/Ort, Liturgiebezug, Werbung (`adConfigs`), Anhänge,
  Kommentare, Sitzplätze/Buchungen,
- Teilnehmer:innen und Dienstanfragen (`participants`, `pastors`,
  `organists`, `sacristans`, `ministryRequests`),
- Kalendererzeugung (`HasDAVCalendarItems`, `Occurence`,
  `EventRecurrenceObserver`, `getCalendarItems`, `rrule`),
- Integrationen und Versandpfade (KonfiApp, YouTube-Konfiguration,
  Benachrichtigungen).

`User` bündelt Profil/Sicherheit, Rollen und Gemeinderechte, Urlaubs-
zuständigkeiten, Sitzplatz-/Benachrichtigungseinstellungen sowie
Kalenderverbindungen (`calendarConnections`) und Kalender-Abonnements. Die
bestehenden Architektur-Baselines dokumentieren die gewachsenen Kanten
zwischen `Models`, `Services`, `Events` und Ausgabemodulen.

## Entscheidung

1. **Keine vorschnelle Event/Worship-Schema-Trennung.** Vor einer
   Datenanalyse, die Beziehungen zu Kasualien, Liturgie, Werbung, Sitzplätzen
   und Serien berücksichtigt, wird `Service` nicht in getrennte führende
   Tabellen aufgeteilt. Die Entscheidung wird als eigener ADR-Nachtrag nur bei
   nachweisbarem Nutzen getroffen.
2. **Lesemodelle und Projektionen bleiben abgeleitet.** Kalenderdaten laufen
   über `CalendarProjector`/`CalendarEntry`; `Service` bleibt führend und
   verliert langfristig die DAV-/Occurrence-Erzeugungslogik zugunsten der
   Projectors und Adapter.
3. **Fachliche Verantwortlichkeiten werden als Services extrahiert:**
   - Präsentation/Ausgabe (Titel-, Orts-, Beschreibungstexte) in einen
     `ServicePresentationService`,
   - Publikation/Werbung in eine Publikationsschicht (ADR 006),
   - Sitzplätze/Buchungen über bestehende `Seating`-Services,
   - Liturgie über `LiturgyService`/`Liturgy`-Module,
   - Zuständigkeiten/Teilnehmende über `CalendarAccessEvaluator` und
     Organisationsmodelle.
4. **`User` wird auf Identität/Sicherheit und Zugriffsscope reduziert.**
   Kalenderverbindungen, Benachrichtigungswünsche und fachliche Zuständigkeiten
   werden über dedizierte Services/Beziehungen angesprochen. Policies bleiben
   die Autoritätsquelle.
5. **Baseline-Kanten gezielt abbauen.** Jede Migration ergänzt zuerst
   Charakterisierungstests, reduziert dann genau eine Kante in der
   Architektur-Baseline und aktualisiert die Dokumentation.

## Umsetzungsreihenfolge

1. Pilot `ServicePresentationService`: reine Text-/Location-Formatierung aus
   `Service` in einen injizierbaren Service mit Kompatibilitätsdelegation
   verschieben; bestehende Ausgaben (Druck, PDF, ICS, UI) per Tests absichern.
   (Umgesetzt für Titel, Beschreibung, Ort, Uhrzeit und Kasualien-Texte;
   bestehende Modellmethoden delegieren kompatibel.)
3. `User`-Entflechtung: Gemeinde-Abonnements werden über
   `UserSubscriptionService` verwaltet; bestehende `User`-Methoden delegieren
   kompatibel.
2. Projector-/Adapter-Anbindung: `HasDAVCalendarItems` schrittweise durch
   `CalendarQueryService` und native Exportadapter ersetzen; `Occurence` bleibt
   technische Projektion.
3. `User`-Entflechtung: Kalender-/Benachrichtigungsbeziehungen als Services
   hinter bestehenden Relationen kapseln; Policies und API-Verträge bleiben
   stabil.
4. Erst danach erneute Prüfung einer Event/Worship-Trennung anhand der
   reduzierten Abhängigkeiten.

## Konsequenzen

Die Migration bleibt inkrementell und testbar; Datenmodelle und APIs bleiben
kompatibel. Der größte Nutzen entsteht durch klarere Verantwortlichkeiten und
reduzierte zyklische Abhängigkeiten, nicht durch eine vorschnelle
Tabellenaufteilung.
